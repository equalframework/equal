<?php
/*
    This file is part of the eQual framework <https://github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\data\adapt\adapters\sql;

use equal\data\adapt\DataAdapter;
use equal\orm\UsageFactory;
use equal\orm\usages\Usage;

class DataAdapterSqlText implements DataAdapter {

    /**
     * Stored secret envelope format: $eq$1$<key-id>$<payload>
     *
     * - eq         identifier of the eQual secret envelope.
     * - 1          version of the envelope format.
     * - key-id     lowercase MD5 hex digest of the decoded CIPHER_KEY (32 characters), used to detect a key mismatch.
     * - payload    base64 encoding of nonce + cipher text.
     *
     * #security
     * Secrets encryption/decryption is exclusively enforced by sodium_crypto_secretbox functions using XSalsa20-Poly1305
     */
    private const SECRET_PREFIX = '$eq$1$';
    private const SECRET_KEY_ID_LENGTH = 32;

    public function getType() {
        return 'sql/text';
    }

    public function castInType(): string {
        return 'string';
    }

    public function castOutType($usage=null): string {
        return 'TEXT';
    }

    /**
     * Handles the conversion to the PHP type equivalent.
     * Adapts the input value from JSON type to PHP type (SQL -> PHP).
     *
     * @param mixed         $value      Value to be adapted.
     * @param string|Usage  $usage      The usage descriptor the adaptation is requested for.
     * @param string        $locale     The locale to be used for adaptation.
     * @return mixed
     */
	public function adaptIn($value, $usage, $locale='en') {
        $result = null;
        if(!is_null($value)) {
            $result = (string) $value;
            if(!($usage instanceof Usage)) {
                $usage = UsageFactory::create((string) $usage);
            }
            if($usage->getType() === 'secret') {
                $result = $this->decryptSecret($result);
            }
        }
        return $result;
    }

    /**
     * Handles the conversion to the type targeted by the DataAdapter.
     * Adapts the input value from PHP type to JSON type (PHP -> SQL).
     *
     * @param mixed         $value      Value to be adapted.
     * @param string|Usage  $usage      The usage descriptor the adaptation is requested for.
     * @param string        $locale     The locale to be used for adaptation.
     * @return mixed
     */
    public function adaptOut($value, $usage, $locale='en') {
        if(is_null($value)) {
            return null;
        }
        if(!($usage instanceof Usage)) {
            $usage = UsageFactory::create((string) $usage);
        }
        $result = (string) $value;
        switch($usage->getType()) {
            case 'password':
                // #todo - use a dedicated private method hashPassword
                if(substr($result, 0, 4) != '$2y$') {
                    $result = password_hash($result, PASSWORD_BCRYPT);
                }
                break;
            case 'secret':
                $result = $this->encryptSecret($result);
                break;
        }
        return $result;
    }

    private function encryptSecret(string $value): string {
        $key = $this->getSecretKey();
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $payload = $nonce . sodium_crypto_secretbox($value, $nonce, $key);
        return self::SECRET_PREFIX . $this->computeSecretKeyId($key) . '$' . base64_encode($payload);
    }

    private function decryptSecret(string $value): string {
        $key = $this->getSecretKey();

        if(strncmp($value, self::SECRET_PREFIX, strlen(self::SECRET_PREFIX)) !== 0) {
            trigger_error('ORM::secret - Invalid secret payload format.', EQ_REPORT_ERROR);
            throw new \Exception('invalid_secret_payload', EQ_ERROR_INVALID_PARAM);
        }

        $envelope = substr($value, strlen(self::SECRET_PREFIX));
        $separator_position = strpos($envelope, '$');
        if($separator_position === false) {
            trigger_error('ORM::secret - Invalid secret payload format.', EQ_REPORT_ERROR);
            throw new \Exception('invalid_secret_payload', EQ_ERROR_INVALID_PARAM);
        }

        $key_id = substr($envelope, 0, $separator_position);
        if(
            strlen($key_id) !== self::SECRET_KEY_ID_LENGTH
            || !ctype_xdigit($key_id)
            || strtolower($key_id) !== $key_id
        ) {
            trigger_error('ORM::secret - Invalid secret key identifier.', EQ_REPORT_ERROR);
            throw new \Exception('invalid_secret_payload', EQ_ERROR_INVALID_PARAM);
        }

        if(!hash_equals($key_id, $this->computeSecretKeyId($key))) {
            trigger_error('ORM::secret - Secret key identifier does not match CIPHER_KEY.', EQ_REPORT_ERROR);
            throw new \Exception('secret_key_mismatch', EQ_ERROR_INVALID_CONFIG);
        }

        $encoded_payload = substr($envelope, $separator_position + 1);
        $payload = base64_decode($encoded_payload, true);
        $minimum_length = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES;

        if(
            $payload === false
            || strlen($payload) < $minimum_length
            || base64_encode($payload) !== $encoded_payload
        ) {
            trigger_error('ORM::secret - Invalid encoded secret payload.', EQ_REPORT_ERROR);
            throw new \Exception('invalid_secret_payload', EQ_ERROR_INVALID_PARAM);
        }

        $nonce = substr($payload, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = substr($payload, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $result = sodium_crypto_secretbox_open($cipher, $nonce, $key);

        if($result === false) {
            trigger_error('ORM::secret - Secret payload authentication failed.', EQ_REPORT_ERROR);
            throw new \Exception('secret_decryption_failed', EQ_ERROR_INVALID_PARAM);
        }

        return $result;
    }

    /**
     * Returns a non-security fingerprint used only to identify the encryption key.
     */
    private function computeSecretKeyId(string $key): string {
        /*
         * #security #security-risk-cwe-327 #security-risk-cwe-328
         * MD5 is used only as a stable key identifier, not as a security measure.
         * Secrets encryption/decryption is exclusively enforced by sodium_crypto_secretbox functions.
         */
        return md5($key);
    }

    private function getSecretKey(): string {
        if(!defined('CIPHER_KEY')) {
            trigger_error('ORM::secret - CIPHER_KEY is not defined.', EQ_REPORT_ERROR);
            throw new \Exception('secret_key_unavailable', EQ_ERROR_INVALID_CONFIG);
        }

        $secret_key = \constant('CIPHER_KEY');

        if(
            !is_string($secret_key)
            || strlen($secret_key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES * 2
            || !ctype_xdigit($secret_key)
        ) {
            trigger_error('ORM::secret - CIPHER_KEY must be a 32-byte hexadecimal representation. Found ' . strlen($secret_key), EQ_REPORT_ERROR);
            throw new \Exception('secret_key_unavailable', EQ_ERROR_INVALID_CONFIG);
        }

        $key = hex2bin($secret_key);
        if($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            trigger_error('ORM::secret - CIPHER_KEY must decode to exactly 32 bytes.', EQ_REPORT_ERROR);
            throw new \Exception('secret_key_unavailable', EQ_ERROR_INVALID_CONFIG);
        }

        return $key;
    }

}
