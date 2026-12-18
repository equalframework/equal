<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\auth\JWT;

$tests = [
    '1001' => [
        'description' => 'JWT round-trips HMAC tokens and rejects verification with the wrong key.',
        'assert'      => function () {
            $payload = ['sub' => 'fixture', 'roles' => ['reader'], 'active' => true];
            $key = 'jwt-test-signing-key';
            $tokens = [
                'HS256' => [JWT::encode($payload, $key), 32],
                'HS384' => [JWT::encode($payload, $key, 'HS384'), 48],
                'HS512' => [JWT::encode($payload, $key, 'HS512'), 64]
            ];

            foreach($tokens as $algorithm => [$token, $signature_length]) {
                if(!preg_match('/\A[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/', $token)) {
                    return false;
                }

                $decoded = JWT::decode($token);
                [$header, $body] = explode('.', $token);
                $message = $header.'.'.$body;

                if($decoded['header']['alg'] !== $algorithm || $decoded['header']['typ'] !== 'JWT'
                    || $decoded['payload'] !== $payload || strlen($decoded['signature']) !== $signature_length
                    || JWT::verify($message, $decoded['signature'], $key, $algorithm) !== 1
                    || JWT::verify($message, $decoded['signature'], 'jwt-test-other-key', $algorithm) !== 0) {
                    return false;
                }
            }

            return true;
        }
    ],

    '1002' => [
        'description' => 'JWT signs with an RSA private key and verifies with its public key.',
        'assert'      => function () {
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
            if($key === false || !openssl_pkey_export($key, $private_key)) {
                throw new RuntimeException('Unable to generate an RSA key pair for the JWT test.');
            }

            $details = openssl_pkey_get_details($key);
            if($details === false) {
                throw new RuntimeException('Unable to retrieve the RSA public key for the JWT test.');
            }

            $payload = ['sub' => 'rsa-fixture'];
            foreach(['RS256', 'RS384', 'RS512'] as $algorithm) {
                $token = JWT::encode($payload, $private_key, $algorithm);
                $decoded = JWT::decode($token);
                [$header, $body] = explode('.', $token);

                if($decoded['header']['alg'] !== $algorithm
                    || $decoded['payload'] !== $payload
                    || JWT::verify($header.'.'.$body, $decoded['signature'], $details['key'], $algorithm) !== 1) {
                    return false;
                }
            }

            return true;
        }
    ],

    '1003' => [
        'description' => 'JWT reports specific decoding errors for malformed tokens.',
        'act'         => function () {
            $token = JWT::encode(['sub' => 'fixture'], 'jwt-test-signing-key');
            [$header, $body, $signature] = explode('.', $token);
            $invalid_json = base64_encode('invalid json');
            $header_without_algorithm = base64_encode('{"typ":"JWT"}');
            $inputs = [
                "$header.$body",
                "$invalid_json.$body.$signature",
                "$header_without_algorithm.$body.$signature",
                "$header.$invalid_json.$signature",
                "$header.$body."
            ];

            $errors = [];
            foreach($inputs as $input) {
                try {
                    JWT::decode($input);
                    $errors[] = null;
                }
                catch(Exception $exception) {
                    $errors[] = $exception->getMessage();
                }
            }
            return $errors;
        },
        'assert'      => fn($errors) => $errors === [
            'jwt_malformed_token',
            'jwt_header_unreadable',
            'jwt_header_missing_algorithm',
            'jwt_payload_unreadable',
            'jwt_signature_unreadable'
        ]
    ]
];
