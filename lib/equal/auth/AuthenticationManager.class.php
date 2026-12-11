<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\auth;

use core\security\AccessToken;
use core\security\factor\TotpKey;
use core\User;
use equal\organic\Service;
use equal\orm\ObjectManager;
use equal\services\Container;

/**
 * Central authentication service for the eQual framework.
 *
 * It discovers and validates access tokens, resolves the authenticated and effective user identities, applies impersonation, issues and renews JWTs,
 * enforces tracked-token revocation and usage limits, coordinates multi-step authentication flows, and calculates the effective assurance level.
 *
 * Authentication proofs describe how the user originally authenticated or subsequently strengthened the session. They are distinct from the access
 * token presented by the current request and from its tracking mode.
 *
 * Each proof stored in the private `auth` claim has the following shape:
 *
 *     [
 *         'method' => string, // non-empty stable method identifier
 *         'exp'    => int     // Unix timestamp; active while exp >= time()
 *     ]
 *
 * Standard eQual flows currently emit these detailed method identifiers:
 *
 * - `pwd`: password verification
 * - `totp`: time-based one-time password
 * - `email_otp`: one-time password delivered by email
 * - `passkey`: WebAuthn/passkey authentication
 * - `email`: proof established by an email authentication flow
 * - `fed`: federated authentication
 * - `api_token`: manually issued, tracked API access token
 *
 * The identifier list is extensible. Any non-empty identifier is accepted, contributes level 1 while active unless a specific rule says otherwise,
 * and is copied unchanged to `amr`. The only built-in AMR normalization is `totp` and `email_otp` to `otp`.
 *
 * Effective authentication levels are calculated dynamically by `getAuthLevel()`. For a JWT, only non-expired proofs contribute:
 *
 * - level 0: no active JWT proof; a valid access token may still identify the request
 * - level 1: one or more active proofs without a level-2 combination, or a previously resolved non-JWT identity such as HTTP Basic authentication
 * - level 2: an active passkey, or active password plus TOTP/email OTP
 * - level 3: reserved; no built-in rule currently grants it
 *
 * JWT `exp` controls how long the access token can identify requests, while each proof `exp` controls how long that proof contributes to assurance.
 * `trk` and `jti` only control server-side token tracking and revocation.
 */
class AuthenticationManager extends Service {

    /**
     * @var integer Final resolved user identifier, after applying impersonation if any.
     */
    private $user_id;

    /**
     * @var integer Authenticated user identifier, before applying impersonation.
     */
    private $authenticated_user_id;

    /**
     * @var array Map for caching decoded tokens.
     */
    private $tokens;

    /**
     * This method cannot be called directly (should be invoked through Singleton::getInstance)
     * @phpstan-ignore constructor.unusedParameter (kept for service-container compatibility)
     */
    protected function __construct(Container $container) {
        // initial configuration
        $this->user_id = 0;
        $this->authenticated_user_id = 0;
        $this->tokens = [];
    }

    public static function constants() {
        return ['AUTH_SECRET_KEY', 'AUTH_ACCESS_TOKEN_VALIDITY', 'AUTH_TOKEN_HTTPS', 'EQ_ROOT_USER_ID'];
    }

    public static function getServiceDependencies(): array {
        return [
            'setting'
        ];
    }

    /**
     * Provides the resolved current user identifier.
     *
     * This method is an alias of userId().
     * It returns the final user id, after applying impersonation if any.
     *
     * @param string|null $token
     * @return int
     */
    public function getUserId($token = null): int {
        return $this->userId($token);
    }

    /**
     * Returns the effective level granted by the current JWT authentication proofs.
     *
     * The level is recalculated at call time and is intentionally not stored as a
     * JWT claim. Level 0 means that no proof currently contributes to assurance;
     * it does not imply that a valid access token cannot identify the request.
     * Without a JWT, a previously resolved authenticated identity has level 1.
     */
    public function getAuthLevel($token = null) {
        $jwt = $this->retrieveAccessToken($token);

        if(!$jwt) {
            return is_null($token) && $this->authenticated_user_id > 0 ? 1 : 0;
        }

        return $this->resolveAuthLevel($this->extractAuthMethods($jwt));
    }

    /**
     * Provide a JWT token based on given user (or current user if known) and `AUTH_SECRET_KEY`.
     *
     * The JWT access token is built on a payload holding:
     *   - id  : the user identifier
     *   - sub : the user identifier
     *   - amr : standard Authentication Methods References as a list of strings
     *   - auth: detailed authentication methods (`method`, `exp`)
     *   - iat : the datetime (timestamp) at which the token was issued
     *   - exp : (optional) the datetime (timestamp) at which the token expires
     *   - trk : is the token tracked or not
     *   - jti : (optional) id of the token to allow tracking
     *
     * Example:
     * {
     *     "id": 42,
     *     "sub": 42,
     *     "iat": 1760000000,
     *     "auth": [
     *         {
     *             "method": "pwd",
     *             "exp": 1760003600
     *         },
     *         {
     *             "method": "totp",
     *             "exp": 1760000900
     *         }
     *     ],
     *     "amr": [
     *         "pwd",
     *         "otp"
     *     ],
     *     "exp": 1760003600,
     *     "trk": true,
     *     "jti": 123
     * }
     *
     * The third argument accepts a list of authentication methods. A single method
     * remains accepted, and its historical singular parameter name is preserved,
     * so existing positional and named calls remain compatible.
     *
     * @param   int $user_id        identifier of the user for whom a token is requested
     * @param   int $validity       validity duration in seconds
     * @param   array $auth_method  authentication methods, or a single method for backward compatibility
     * @param   int $jti            id of the AccessToken to track it (non-tracked tokens are stateless)
     * @return  string              token using JWT format (https://tools.ietf.org/html/rfc7519)
     */
    public function token(int $user_id = 0, int $validity = 0, array $auth_method = [], int $jti = 0) {
        $issued_at = time();
        $token_expiry = $validity ? $issued_at + $validity : PHP_INT_MAX;

        // Keep accepting the historical single-method argument shape.
        $auth_methods = isset($auth_method['method']) ? [$auth_method] : $auth_method;
        $auth_methods = $this->extractAuthMethods(['auth' => $auth_methods], 'invalid_authentication');

        $payload = [
            // internal user identifier (non-standard claim)
            'id'    => $user_id ?: $this->user_id,

            // subject of the token (standard JWT claim) - represents the authenticated user
            'sub'   => $user_id ?: $this->user_id,

            // Issued At (standard JWT claim) - timestamp when the token was generated
            'iat'   => $issued_at,

            // Tracking flag (non-standard claim) - Indicates whether the token is tracked server-side (e.g. stored in DB)
            // If true, the token can be revoked (blacklist check required)
            // If false, the token is considered stateless (no server-side validation beyond signature/exp)
            'trk'   => $jti > 0
        ];

        $payload['auth'] = array_values($auth_methods);
        $payload['amr'] = $this->extractAmrReferences($auth_methods);

        // handle expiry
        if($validity) {
            $payload['exp'] = $token_expiry;
        }
        // handle token id for tracking
        if($jti > 0) {
            $payload['jti'] = $jti;
        }

        return $this->encodeToken($payload);
    }

    /**
     * Issue a short-lived token authorizing the continuation of an authentication flow.
     *
     * Authentication continuation tokens deliberately omit the access-token `id` claim so they
     * cannot be accepted by `retrieveAccessToken()` as authenticated sessions.
     *
     * @param int    $user_id         identifier of the user who passed password authentication
     * @param string $next_auth_method authentication method allowed to continue the flow (totp, email_otp)
     * @param int    $validity        continuation validity duration in seconds
     * @param array  $auth_methods    authentication methods established before the continuation
     * @return string                 signed authentication continuation token using JWT format
     */
    public function issueAuthContinuationToken(
        int $user_id,
        string $next_auth_method,
        int $validity,
        array $auth_methods
    ): string {
        $issued_at = time();

        if($user_id <= 0) {
            throw new \Exception('invalid_user', EQ_ERROR_INVALID_USER);
        }

        if($next_auth_method === '' || $validity <= 0) {
            throw new \Exception('invalid_token', EQ_ERROR_INVALID_PARAM);
        }

        $auth_methods = $this->extractAuthMethods(
            ['auth' => $auth_methods],
            'invalid_authentication'
        );

        $has_active_password_proof = false;
        foreach($auth_methods as $auth_method) {
            if($auth_method['method'] === 'pwd' && $auth_method['exp'] >= $issued_at) {
                $has_active_password_proof = true;
                break;
            }
        }

        if(!$has_active_password_proof) {
            throw new \Exception('invalid_authentication', EQ_ERROR_INVALID_PARAM);
        }

        return $this->encodeToken([
            'type'          => 'mfa_challenge',
            'mfa_method'    => $next_auth_method,
            'auth'          => $auth_methods,
            'amr'           => $this->extractAmrReferences($auth_methods),
            'sub'           => $user_id,
            'iat'           => $issued_at,
            'exp'           => $issued_at + $validity
        ]);
    }

    /**
     * Verify and return a signed authentication continuation for the expected method.
     *
     * @param string $token                signed authentication continuation token
     * @param string $expected_auth_method authentication method attempting to consume the continuation
     * @return array                       validated continuation payload
     * @throws \Exception
     */
    public function verifyAuthContinuationToken(string $token, string $expected_auth_method): array {
        try {
            $decoded = $this->decodeToken($token);

            if(
                !is_array($decoded)
                || ($decoded['header']['alg'] ?? null) !== 'HS256'
                || !$this->verifyToken($token)
            ) {
                throw new \Exception('invalid_token');
            }
        }
        catch(\Throwable $exception) {
            throw new \Exception('invalid_token', EQ_ERROR_NOT_ALLOWED);
        }

        $payload = $decoded['payload'] ?? null;
        if(
            !is_array($payload)
            || ($payload['type'] ?? null) !== 'mfa_challenge'
            || !is_string($payload['mfa_method'] ?? null)
            || $payload['mfa_method'] === ''
            || $payload['mfa_method'] !== $expected_auth_method
            || !is_int($payload['sub'] ?? null)
            || $payload['sub'] <= 0
            || !is_int($payload['iat'] ?? null)
            || !is_int($payload['exp'] ?? null)
            || !is_array($payload['auth'] ?? null)
            || !is_array($payload['amr'] ?? null)
            || array_key_exists('id', $payload)
        ) {
            throw new \Exception('invalid_token', EQ_ERROR_INVALID_PARAM);
        }

        $now = time();
        if($payload['iat'] > $now || $payload['exp'] < $now) {
            throw new \Exception('expired_token', EQ_ERROR_INVALID_PARAM);
        }

        $auth_methods = $this->extractAuthMethods($payload, 'invalid_token');
        if(
            $payload['auth'] !== $auth_methods
            || ($payload['amr'] ?? null) !== $this->extractAmrReferences($auth_methods)
        ) {
            throw new \Exception('invalid_token', EQ_ERROR_INVALID_PARAM);
        }

        $has_active_password_proof = false;
        foreach($auth_methods as $auth_method) {
            if($auth_method['method'] === 'pwd' && $auth_method['exp'] >= $now) {
                $has_active_password_proof = true;
                break;
            }
        }

        if(!$has_active_password_proof) {
            throw new \Exception('expired_token', EQ_ERROR_INVALID_PARAM);
        }

        return $payload;
    }

    /**
     * Issue an access token after a controller has verified an authentication method.
     *
     * When the request already carries a valid access token, the method is added
     * without extending the token lifetime. Otherwise a new token is created and
     * any methods established by a preceding authentication challenge are restored.
     *
     * Expected `$auth_method` structure:
     * - `method` (string): non-empty authentication method identifier
     * - `exp` (int): Unix timestamp until which the method remains valid
     *
     * @param int   $user_id               identifier of the user authenticated by the method
     * @param array $auth_method           verified authentication method
     * @param array $previous_auth_methods methods established before the current method
     * @return string                      token using JWT format
     */
    public function issueAccessToken(int $user_id, array $auth_method, array $previous_auth_methods = []): string {
        if($user_id <= 0) {
            throw new \Exception('invalid_user', EQ_ERROR_INVALID_USER);
        }

        $jwt = $this->retrieveAccessToken();
        if($jwt) {
            if((int) $jwt['id'] !== $user_id) {
                throw new \Exception('authenticated_user_mismatch', EQ_ERROR_NOT_ALLOWED);
            }

            return $this->addAuthMethod($auth_method);
        }

        $auth_methods = $previous_auth_methods;
        $auth_methods[] = $auth_method;

        return $this->token(
            $user_id,
            constant('AUTH_ACCESS_TOKEN_VALIDITY'),
            $auth_methods
        );
    }

    /**
     * Add or refresh an authentication on the current JWT without extending its lifetime.
     *
     */
    public function addAuthMethod(array $auth_method, $jwt = null): string {
        $jwt = $this->retrieveAccessToken($jwt);
        if(is_null($jwt)) {
            throw new \Exception('unable_to_retrieve_access_token');
        }

        [$auth_method] = $this->extractAuthMethods(['auth' => [$auth_method]], 'invalid_auth_method');

        $auth_methods = $this->extractAuthMethods($jwt);

        foreach($auth_methods as $index => $existing_auth_method) {
            if($existing_auth_method['method'] === $auth_method['method']) {
                unset($auth_methods[$index]);
            }
        }
        $auth_methods[] = $auth_method;
        $auth_methods = array_values($auth_methods);

        $jwt['auth'] = $auth_methods;
        $jwt['amr'] = $this->extractAmrReferences($auth_methods);
        // Remove the former assurance snapshot when reissuing a legacy token.
        unset($jwt['acr']);

        return $this->encodeToken($jwt);
    }

    /**
     * Provide a renewed JWT token adding given validity time.
     *
     * @param int $validity duration in seconds
     * @return  string
     * @throws \Exception
     */
    public function renewedToken(int $validity = 0) {
        $jwt = $this->retrieveAccessToken();

        if(is_null($jwt)) {
            throw new \Exception('unable_to_retrieve_access_token');
        }

        $payload = [
            'id'    => $jwt['id'],
            'sub'   => $jwt['sub'] ?? $jwt['id'],
            'iat'   => time(),
            'trk'   => $jwt['trk'] ?? false,
            'exp'   => time() + $validity
        ];

        $auth_methods = $this->extractAuthMethods($jwt);

        $payload['auth'] = $auth_methods;
        $payload['amr'] = $this->extractAmrReferences($auth_methods);

        if(isset($jwt['jti'])) {
            $payload['jti'] = $jwt['jti'];
        }

        return $this->encodeToken($payload);
    }

    /**
     * Encode an array to a JWT token
     *
     * @param  $payload array representation of the object to be encoded
     *
     * @return string token using JWT format (https://tools.ietf.org/html/rfc7519)
     * @deprecated use encodeToken instead
     */
    public function encode(array $payload) {
        return JWT::encode($payload, $this->retrieveAuthSecretKey());
    }

    /**
     * Encode an array to a JWT token
     *
     * @param  $payload array representation of the object to be encoded
     *
     * @return string token using JWT format (https://tools.ietf.org/html/rfc7519)
     */
    public function encodeToken(array $payload) {
        return JWT::encode($payload, $this->retrieveAuthSecretKey());
    }

    /**
     * Create a stored AccessToken and return it as a token
     *
     * @param   int $user_id        identifier of the user for whom a token is requested
     * @param   int $validity       validity duration in seconds
     *
     * @return string token using JWT format (https://tools.ietf.org/html/rfc7519)
     * @deprecated  use `::issueTrackedAccessToken()`, `::issueAccessToken()` or `::token()` instead
     */
    public function createAccessToken(int $user_id, int $validity = 0) {
        return $this->issueTrackedAccessToken($user_id, $validity);
    }

    /**
     * Issue a server-tracked API credential that can be revoked independently.
     *
     * The `api_token` proof describes how access was granted. It must not be
     * confused with the JWT transport used by every cookie or Bearer request.
     * Tracking is represented separately by the `trk` and `jti` claims.
     */
    public function issueTrackedAccessToken(int $user_id, int $validity = 0) {
        $accessToken = AccessToken::create([
                'user_id'   => $user_id,
                'expiry'    => ($validity) ? (time() + $validity) : null
            ])
            ->first();

        $auth_method = [
            'method'    => 'api_token',
            'exp'       => $validity ? time() + $validity : PHP_INT_MAX
        ];

        return $this->token($user_id, $validity, $auth_method, $accessToken['id']);
    }

    /**
     * Return authentication methods from the private auth claim.
     *
     * Legacy fields such as `level` are deliberately ignored because assurance is
     * resolved from the complete set of methods. When an error key is provided,
     * invalid methods are rejected; otherwise they are ignored so legacy tokens
     * with an unusable method remain readable.
     */
    private function extractAuthMethods(array $jwt, ?string $error_key = null): array {
        $auth_state = $jwt['auth'] ?? [];
        if(!is_array($auth_state)) {
            return [];
        }

        $result = [];
        foreach($auth_state as $auth_method) {
            if(
                !is_array($auth_method)
                || !isset($auth_method['method'], $auth_method['exp'])
                || !is_string($auth_method['method'])
                || $auth_method['method'] === ''
                || !is_int($auth_method['exp'])
            ) {
                if(!is_null($error_key)) {
                    throw new \Exception($error_key, EQ_ERROR_INVALID_PARAM);
                }
                continue;
            }

            $result[] = [
                'method'    => $auth_method['method'],
                'exp'       => $auth_method['exp']
            ];
        }

        return $result;
    }

    /**
     * Resolve assurance from non-expired authentication methods according to the eQual policy.
     *
     * Level 0 means no proof currently contributes to assurance, even though a
     * valid access token can still identify the request. Level 1 requires at
     * least one active proof. Level 2 requires an active user-verified passkey,
     * or an active password combined with active TOTP or email OTP. Level 3 is
     * reserved and is not currently produced.
     *
     * This is an eQual application policy inspired by Authentication Assurance
     * Levels, not a claim of strict NIST conformance.
     *
     * @see https://pages.nist.gov/800-63-4/sp800-63b/aal/
     */
    private function resolveAuthLevel(array $auth_methods): int {
        $active_auth_methods = [];
        $now = time();

        foreach($auth_methods as $auth_method) {
            if($auth_method['exp'] >= $now) {
                $active_auth_methods[$auth_method['method']] = $auth_method;
            }
        }

        if(!$active_auth_methods) {
            return 0;
        }

        if(isset($active_auth_methods['passkey'])) {
            return 2;
        }

        if(
            isset($active_auth_methods['pwd'])
            && (isset($active_auth_methods['totp']) || isset($active_auth_methods['email_otp']))
        ) {
            return 2;
        }

        return 1;
    }

    /**
     * Return standard Authentication Method References for the given methods.
     */
    private function extractAmrReferences(array $auth_methods): array {
        $result = [];
        foreach($auth_methods as $auth_method) {
            $amr = $this->extractAmrReference($auth_method['method']);
            if(!in_array($amr, $result, true)) {
                $result[] = $amr;
            }
        }

        return $result;
    }

    /**
     * Map a detailed eQual method to its Authentication Method Reference.
     *
     * Known projections are `pwd` to `pwd`, `totp` and `email_otp` to `otp`,
     * `passkey` to `passkey`, `email` to `email`, `fed` to `fed`, and
     * `api_token` to `api_token`. Extension identifiers are preserved unchanged.
     */
    private function extractAmrReference(string $method): string {
        if(in_array($method, ['totp', 'email_otp'], true)) {
            return 'otp';
        }

        return $method;
    }

    public function decodeToken($jwt) {
        $decoded = '';
        if(isset($this->tokens[$jwt])) {
            $decoded = $this->tokens[$jwt];
        }
        else {
            $decoded = JWT::decode($jwt);
            $this->tokens[$jwt] = $decoded;
        }
        return $decoded;
    }


    /**
     * This method is intended to check a token validity.
     * Given token can be used for any purpose (not only auth).
     */
    public function verifyToken($jwt) {
        $key = $this->retrieveAuthSecretKey();

        $parts = explode('.', $jwt, 3);
        if(count($parts) < 3) {
            return false;
        }

        list($headb64, $bodyb64, $sig64) = $parts;

        $token = $this->decodeToken($jwt);
        if(!is_array($token) || !isset($token['signature']) || !isset($token['signature']) || !isset($token['header']['alg'])) {
            return false;
        }

        return JWT::verify("$headb64.$bodyb64", $token['signature'], $key, $token['header']['alg']);
    }

    /**
     * Ensure that JWT operations never use a missing or empty authentication secret.
     */
    private function retrieveAuthSecretKey(): string {
        $key = constant('AUTH_SECRET_KEY');

        if(!is_string($key) || $key === '') {
            trigger_error('AAA::AUTH_SECRET_KEY must be configured as a non-empty string.', EQ_REPORT_ERROR);
            throw new \Exception('invalid_auth_secret_key', EQ_ERROR_INVALID_CONFIG);
        }
        return $key;
    }

    /**
     * Attempts to decode the JWT token from the received HTTP request, or uses the provided token if specified.
     *
     * @param string $jwt   The JSON Web Token (JWT) string to decode. If not provided, the function will attempt to extract the token from the HTTP request.
     *
     * @return array|null   Decoded, non-expired access token payload, including standard `amr` and private `auth` claims (@see `token()` method).
     */
    public function retrieveAccessToken($jwt = null) {

        $result = null;

        if(!$jwt) {
            // check the request headers for a JWT
            $context = $this->container->get('context');

            /** @var \equal\http\HttpRequest  */
            $request = $context->httpRequest();

            $jwt = $request->cookie('access_token');

            // no token found : fallback to Authorization header
            if(!$jwt) {
                $auth_header = $request->header('Authorization');

                if($auth_header) {
                    if(strpos($auth_header, 'Bearer ') !== false) {
                        // retrieve JWT token
                        [$jwt] = sscanf($auth_header, 'Bearer %s');
                    }
                }
            }
        }

        if($jwt) {
            try {
                if(!$this->verifyToken($jwt)){
                    throw new \Exception('jwt_invalid_signature');
                }

                $decoded = $this->decodeToken($jwt);

                if(!isset($decoded['payload']['id']) || $decoded['payload']['id'] <= 0) {
                    throw new \Exception('jwt_invalid_payload');
                }

                if(isset($decoded['payload']['exp']) && $decoded['payload']['exp'] < time()) {
                    return null;
                }

                $result = $decoded['payload'];
            }
            catch(\Exception $e) {
                trigger_error("API::Unable to decode token: " . $e->getMessage(), EQ_REPORT_ERROR);
            }
        }

        return $result;
    }

    /**
     * Provides the authenticated user identifier, before applying impersonation.
     *
     * This is normally the user id provided by the access token.
     * If no authenticated user has been resolved yet, this method resolves the
     * current user first.
     *
     * @param string|null $token
     * @return int
     */
    public function authenticatedUserId($token = null): int {
        if($this->authenticated_user_id > 0) {
            return $this->authenticated_user_id;
        }

        $this->userId($token);

        return $this->authenticated_user_id;
    }

    /**
     * Retrieves the identifier of the current user.
     * If not resolved yet, this method attempts to retrieve the user based on a token or HTTP header.
     * When called via CLI, it always returns the root ID .
     *
     * @return  integer     Upon success, the id of the current user is returned. Otherwise, this method returns 0.
     */
    public function userId($token=null) {
        // unless already resolved, grant all rights when using CLI
        if($this->user_id <= 0 && php_sapi_name() === 'cli') {
            $this->user_id = EQ_ROOT_USER_ID;
        }

        // if already resolved, return user_id
        if($this->user_id > 0) {
            return $this->user_id;
        }

        /** @var ObjectManager $orm */
        $orm = $this->container->get('orm');

        try {
            $authenticated_user_id = 0;
            $tracked_token = null;

            // retrieve JWT payload
            $jwt = $this->retrieveAccessToken($token);

            // decode and verify token, if found
            if($jwt) {
                if(isset($jwt['exp']) && $jwt['exp'] < time()) {
                    // generate a 401 Unauthorized HTTP response
                    throw new \Exception('auth_expired_token', EQ_ERROR_INVALID_USER);
                }
                if(isset($jwt['trk']) && $jwt['trk'] && !empty($jwt['jti'])) {
                    $tk_ids = $orm->search('core\security\AccessToken', ['jti', '=', $jwt['jti']]);
                    $tks = $orm->read(
                        'core\security\AccessToken',
                        $tk_ids,
                        ['id', 'is_revoked', 'use_count', 'use_limit']
                    );
                    $tk = current($tks);
                    if($tk && $tk['is_revoked']) {
                        // generate a 401 Unauthorized HTTP response
                        throw new \Exception('auth_revoked_token', EQ_ERROR_INVALID_USER);
                    }
                    if(
                        $tk
                        && isset($tk['use_limit'])
                        && (int) $tk['use_count'] >= (int) $tk['use_limit']
                    ) {
                        // generate a 401 Unauthorized HTTP response
                        throw new \Exception('auth_token_use_limit_reached', EQ_ERROR_INVALID_USER);
                    }
                    $tracked_token = $tk ?: null;
                }
                $authenticated_user_id = $jwt['id'];
            }
            if($authenticated_user_id > 0) {
                // validate the real authenticated user
                $this->assertActiveUser($authenticated_user_id);

                // remember authenticated user before applying impersonation
                $this->authenticated_user_id = $authenticated_user_id;

                // resolve the final user (target user may exist without being active/validated/confirmed)
                $this->user_id = $this->resolveUserId($authenticated_user_id);

                if($tracked_token && isset($tracked_token['use_limit'])) {
                    $orm->write(
                        'core\security\AccessToken',
                        [$tracked_token['id']],
                        [
                            'last_use'     => time(),
                            'use_count'    => (int) $tracked_token['use_count'] + 1
                        ]
                    );
                }
            }
        }
        catch(\Exception $e) {
            trigger_error("AAA::unable to retrieve user ID: " . $e->getMessage(), EQ_REPORT_WARNING);
            $this->user_id = 0;
        }

        return $this->user_id;
    }

    /**
     * Attempts to authenticate a user based on given login and password, and set internal `user_id` accordingly.
     *
     * @throws \Exception    Raises an exception in case the credentials are not related to a user.
     */
    public function authenticate($login, $password) {
        $orm = $this->container->get('orm');

        $errors = $orm->validate('core\User', [], ['login' => $login, 'password' => $password]);
        if(count($errors)) {
            // #memo - invalid provided password counts as an attempt and returns a HTTP 401
            throw new \Exception('invalid_credentials', EQ_ERROR_INVALID_USER);
        }

        $ids = $orm->search('core\User', ['login', '=', $login]);
        if(!is_array($ids) || !count($ids)) {
            throw new \Exception('invalid_credentials', EQ_ERROR_INVALID_USER);
        }

        $list = $orm->read('core\User', $ids, ['id', 'login', 'password', 'allow_auth']);
        $user = current($list);

        if(!$user['allow_auth']) {
            throw new \Exception('authentication_not_allowed', EQ_ERROR_NOT_ALLOWED);
        }

        if(!password_verify($password, $user['password'])) {
            throw new \Exception('invalid_credentials', EQ_ERROR_INVALID_USER);
        }

        // remember current user identifier
        $this->user_id = $user['id'];

        return $this;
    }

    /**
     * Resolve the next authentication method required after the current method.
     *
     * Only password-originated flows currently define a continuation policy.
     * Other authentication methods do not require an additional method.
     *
     * TOTP takes precedence when it is enabled and required for the user.
     * Email OTP is used as a fallback when required by the user's settings.
     *
     * @param string $current_auth_method authentication method that initiated the flow
     * @return string|null Next required authentication method, or null when no continuation is required.
     * @throws \Exception
     */
    public function resolveNextAuthMethod(string $current_auth_method): ?string {
        $user_id = $this->userId();

        $user = User::id($user_id)
            ->read(['validated', 'allow_auth'])
            ->first();

        if(!$user) {
            throw new \Exception('user_not_found', EQ_ERROR_INVALID_USER);
        }

        if(!$user['validated']) {
            throw new \Exception('user_not_validated', EQ_ERROR_NOT_ALLOWED);
        }

        if(!$user['allow_auth']) {
            throw new \Exception('not_allowed', EQ_ERROR_NOT_ALLOWED);
        }

        if($current_auth_method !== 'pwd') {
            return null;
        }

        $setting = $this->inject('setting');
        $security_selectors = $setting->getSecuritySelectors($user['id']);

        $totp_enabled = $setting->getValue(
            'core',
            'security',
            'auth.totp.enabled',
            null,
            $security_selectors
        );

        if($totp_enabled) {
            $totp_required = $setting->getValue(
                'core',
                'security',
                'auth.password.totp_required',
                null,
                $security_selectors
            );

            if($totp_required) {
                $totp_key = TotpKey::search([
                        ['user_id', '=', $user['id']],
                        ['type', '=', 'totp'],
                        ['status', '=', 'active']
                    ])
                    ->read(['failed_attempts'])
                    ->first();

                if($totp_key) {
                    $allowed_failed_attempts = $setting->getValue(
                        'core',
                        'security',
                        'auth.totp.allowed_failed_attempts',
                        5
                    );

                    if($totp_key['failed_attempts'] >= $allowed_failed_attempts) {
                        throw new \Exception('allowed_failed_attempts_reached', EQ_ERROR_NOT_ALLOWED);
                    }
                }

                return 'totp';
            }
        }

        $email_otp_enabled = $setting->getValue(
            'core',
            'security',
            'auth.email_otp.enabled',
            null,
            $security_selectors
        );

        if($email_otp_enabled) {
            $email_otp_required = $setting->getValue(
                'core',
                'security',
                'auth.password.email_otp_required',
                null,
                $security_selectors
            );

            if($email_otp_required) {
                return 'email_otp';
            }
        }

        return null;
    }

    /**
     * Switch to another user account.
     * This operation impacts all scripts within the current call stack (cascade), so it has to be used carefully.
     * In most situations, switching to ROOT has to be reverted as soon as possible by switching back to current user.
     *
     * @param   $user_id    integer Identifier of an existing user account.
     */
    public function su(int $user_id = EQ_ROOT_USER_ID) {
        if($user_id >= 0) {
            // update current user identifier
            $this->authenticated_user_id = $user_id;
            $this->user_id = $user_id;
        }
        return $this;
    }

    /**
     * Checks whether the given user exists and is allowed to authenticate.
     *
     * @throws \Exception
     */
    private function assertActiveUser(int $user_id): void {
        /** @var ObjectManager $orm */
        $orm = $this->container->get('orm');

        $list = $orm->read('core\User', [$user_id], ['id', 'deleted', 'validated', 'status']);

        if(!is_array($list) || !count($list)) {
            throw new \Exception('non_existing_user', EQ_ERROR_INVALID_USER);
        }

        $user = current($list);

        if($user['deleted'] || !$user['validated'] || !in_array($user['status'], ['validated', 'confirmed'], true)) {
            throw new \Exception('invalid_user', EQ_ERROR_INVALID_USER);
        }
    }

    /**
     * Checks whether the given user exists.
     *
     * @throws \Exception
     */
    private function assertExistingUser(int $user_id): void {
        /** @var ObjectManager $orm */
        $orm = $this->container->get('orm');

        $list = $orm->read('core\User', [$user_id], ['id']);

        if(!is_array($list) || !count($list)) {
            throw new \Exception('non_existing_user', EQ_ERROR_INVALID_USER);
        }
    }

    /**
     * Resolves the final user id by applying impersonation settings, if any.
     *
     * The given user id is the authenticated user id. It has already been validated as an active user before this method is called.
     * The impersonation target only needs to exist. It does not need to be active, validated or confirmed.
     *
     * @param int $user_id Authenticated user id.
     * @return int Final resolved user id.
     */
    private function resolveUserId(int $user_id): int {
        if($user_id <= 0) {
            return 0;
        }

        $setting = $this->inject('setting');

        $allowed = $setting->getValue(
            'core', 'security', 'impersonation.allowed',
            false,
            ['user_id' => $user_id]
        );

        if(!$allowed) {
            return $user_id;
        }

        $enabled = $setting->getValue(
            'core', 'security', 'impersonation.enabled',
            false,
            ['user_id' => $user_id]
        );

        if(!$enabled) {
            return $user_id;
        }

        $target_user_id = (int) $setting->getValue(
            'core', 'security', 'impersonation.user_id',
            0,
            ['user_id' => $user_id]
        );

        if(!$target_user_id || $target_user_id <= 0) {
            return $user_id;
        }

        if($target_user_id === $user_id) {
            return $user_id;
        }

        $expiry = (int) $setting->getValue(
            'core', 'security', 'impersonation.expiry',
            null,
            ['user_id' => $user_id]
        );

        if($expiry && $expiry < time()) {
            return $user_id;
        }

        try {
            $this->assertExistingUser($target_user_id);
        }
        catch(\Exception $e) {
            trigger_error("AAA::invalid impersonation target: " . $e->getMessage(), EQ_REPORT_WARNING);
            return $user_id;
        }

        return $target_user_id;
    }
}
