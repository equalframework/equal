<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\http\HttpRequest;

// announce script and fetch parameters values
[$params, $providers] = eQual::announce([
    'description'   => "Attempt to auth a user with a Microsoft OAuth access token.",
    'params'        => [
        'network_token' => [
            'type'          => 'string',
            'description'   => 'Valid Microsoft OAuth access token.',
            'required'      => true
        ]
    ],
    'access'        => [
        'visibility'    => 'public'
    ],
    'response'      => [
        'content-type'  => 'application/json',
        'charset'       => 'utf-8',
        'accept-origin' => '*'
    ],
    'constants'     => ['AUTH_ACCESS_TOKEN_VALIDITY'],
    'providers'     => ['context', 'orm', 'auth']
]);

/**
 * @var \equal\orm\ObjectManager            $orm
 * @var \equal\php\Context                  $context
 * @var \equal\auth\AuthenticationManager   $auth
 */
['orm' => $orm, 'context' => $context, 'auth' => $auth] = $providers;

// Retrieve the account attached to the Microsoft OAuth token.
$oauthRequest = new HttpRequest(
    'GET /v1.0/me?$select=mail,userPrincipalName,givenName,surname',
    [
        'Host'          => 'graph.microsoft.com:443',
        'Authorization' => 'Bearer '.$params['network_token']
    ]
);
$response = $oauthRequest->send();

if(!is_null($response->get('error'))) {
    throw new Exception('user_invalid_auth', EQ_ERROR_NOT_ALLOWED);
}

$data = $response->getBody();
$login = $data['mail'] ?? $data['userPrincipalName'] ?? '';
$firstname = $data['givenName'] ?? '';
$lastname = $data['surname'] ?? '';

$login = strtolower(trim($login));

if(!filter_var($login, FILTER_VALIDATE_EMAIL)) {
    throw new Exception('oauth_invalid_email', EQ_ERROR_INVALID_USER);
}

// Check if an account has already been created for this email address.
$ids = $orm->search('core\User', ['login', '=', $login]);

if($ids < 0) {
    throw new Exception('action_failed', EQ_ERROR_UNKNOWN);
}

if(count($ids) > 0) {
    $user_id = $ids[0];
}
else {
    // Generate a temporary password: authentication is delegated to Microsoft.
    $password = '';
    $dict = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890';
    $len = strlen($dict) - 1;
    for($i = 0; $i < 10; $i++) {
        $password .= $dict[random_int(0, $len)];
    }

    eQual::run('do', 'core_user_signup', [
        'email'         => $login,
        'username'      => $login,
        'password'      => $password,
        'firstname'     => $firstname,
        'lastname'      => $lastname,
        'send_confirm'  => false
    ]);

    $auth->authenticate($login, $password);
    $user_id = $auth->userId();
}

if($user_id <= 0) {
    throw new Exception('action_failed', EQ_ERROR_UNKNOWN);
}

$orm->update('core\User', $user_id, [
    'validated' => true
]);

$auth_method = [
    'method'    => 'fed',
    'exp'       => time() + constant('AUTH_ACCESS_TOKEN_VALIDITY')
];

$jwt = $auth->retrieveAccessToken();
if($jwt && (int) $jwt['id'] !== (int) $user_id) {
    throw new Exception('authenticated_user_mismatch', EQ_ERROR_NOT_ALLOWED);
}

if($jwt) {
    $access_token = $auth->addAuthMethod($auth_method);
}
else {
    $access_token = $auth->token($user_id, constant('AUTH_ACCESS_TOKEN_VALIDITY'), $auth_method);
}

$context
    ->httpResponse()
    ->cookie('access_token', $access_token)
    ->body(['access_token' => $access_token])
    ->send();
