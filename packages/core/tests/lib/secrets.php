<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use core\security\Credential;
use core\security\CredentialType;

global $test;

$tests = [

    '6101' => [
            'description' => 'Secret usage: ORM values are encrypted in storage and decrypted when loaded.',
            'arrange'     => function () {
                    if(
                        !function_exists('sodium_crypto_secretbox')
                        || !defined('CIPHER_KEY')
                        || strlen((string) constant('CIPHER_KEY')) === 0
                    ) {
                        return [
                            'id'          => 0,
                            'unavailable' => true
                        ];
                    }

                    $credential_type = CredentialType::create([
                            'code'            => 'secret_usage_integration_test_6101',
                            'description'     => 'Credential type used by the secret usage integration test.',
                            'secret_template' => '{"token":"credential-secret-integration-value"}'
                        ])
                        ->read(['id'])
                        ->first();

                    $credential = Credential::draft([
                            'name'               => 'Secret usage integration test',
                            'credential_type_id' => $credential_type['id']
                        ])
                        ->update([
                            'secret_input' => '{"token":"credential-secret-integration-value"}'
                        ])
                        ->read(['id'])
                        ->first();

                    return [
                        'id'                 => $credential['id'] ?? 0,
                        'credential_type_id' => $credential_type['id'] ?? 0,
                        'unavailable'        => false
                    ];
                },
            'act'         => function ($fixtures) {
                    if($fixtures['unavailable']) {
                        return $fixtures;
                    }

                    ['orm' => $orm, 'db' => $db] = eQual::inject(['orm', 'db']);
                    $stored_records = $db->getRecords(
                        Credential::getModelTable(),
                        ['secret'],
                        [$fixtures['id']]
                    );
                    $stored_record = $db->fetchArray($stored_records);
                    $loaded_records = $orm->read(
                        Credential::class,
                        [$fixtures['id']],
                        ['secret']
                    );
                    $stored_value = $stored_record['secret'] ?? null;
                    $loaded_value = $loaded_records[$fixtures['id']]['secret'] ?? null;

                    return $fixtures + [
                        'stored_is_encrypted' => is_string($stored_value)
                            && strpos($stored_value, '$eq$1$') === 0
                            && strpos($stored_value, 'credential-secret-integration-value') === false,
                        'loaded_is_clear' => $loaded_value === '{"token":"credential-secret-integration-value"}'
                    ];
                },
            'assert'      => function ($result) {
                    return !$result['unavailable']
                        && ($result['id'] ?? 0) > 0
                        && ($result['stored_is_encrypted'] ?? false)
                        && ($result['loaded_is_clear'] ?? false);
                },
            'rollback'    => function ($result) {
                    $id = $result['id'] ?? 0;
                    if($id > 0) {
                        Credential::id($id)->delete(true);
                    }
                    $credential_type_id = $result['credential_type_id'] ?? 0;
                    if($credential_type_id > 0) {
                        CredentialType::id($credential_type_id)->delete(true);
                    }
                }
        ],

    '6102' => [
            'description' => 'Secret usage: identical clear values produce different encrypted storage payloads.',
            'arrange'     => function () {
                    if(
                        !function_exists('sodium_crypto_secretbox')
                        || !defined('CIPHER_KEY')
                        || strlen((string) constant('CIPHER_KEY')) === 0
                    ) {
                        return [
                            'ids'         => [],
                            'unavailable' => true
                        ];
                    }

                    $credential_type = CredentialType::create([
                            'code'            => 'secret_usage_integration_test_6102',
                            'description'     => 'Credential type used by the secret usage integration test.',
                            'secret_template' => '{"token":""}'
                        ])
                        ->read(['id'])
                        ->first();

                    $ids = [];
                    foreach(['A', 'B'] as $suffix) {
                        $credential = Credential::draft([
                                'name'               => "Secret usage integration test {$suffix}",
                                'credential_type_id' => $credential_type['id']
                            ])
                            ->update([
                                'secret_input' => '{"token":"repeated-secret-integration-value"}'
                            ])
                            ->read(['id'])
                            ->first();
                        $ids[] = $credential['id'] ?? 0;
                    }

                    return [
                        'ids'                => $ids,
                        'credential_type_id' => $credential_type['id'] ?? 0,
                        'unavailable'       => false
                    ];
                },
            'act'         => function ($fixtures) {
                    if($fixtures['unavailable']) {
                        return $fixtures;
                    }

                    ['db' => $db] = eQual::inject(['db']);
                    $stored_records = $db->getRecords(
                        Credential::getModelTable(),
                        ['id', 'secret'],
                        $fixtures['ids']
                    );
                    $stored_values = [];
                    while($stored_record = $db->fetchArray($stored_records)) {
                        $stored_values[$stored_record['id']] = $stored_record['secret'];
                    }

                    $first_value = $stored_values[$fixtures['ids'][0]] ?? null;
                    $second_value = $stored_values[$fixtures['ids'][1]] ?? null;

                    return $fixtures + [
                        'both_are_encrypted' => is_string($first_value)
                            && is_string($second_value)
                            && strpos($first_value, '$eq$1$') === 0
                            && strpos($second_value, '$eq$1$') === 0
                            && strpos($first_value, 'repeated-secret-integration-value') === false
                            && strpos($second_value, 'repeated-secret-integration-value') === false,
                        'payloads_are_distinct' => $first_value !== $second_value
                    ];
                },
            'assert'      => function ($result) {
                    $ids = $result['ids'] ?? [];
                    if(
                        $result['unavailable']
                        || count($ids) !== 2
                    ) {
                        return false;
                    }

                    return ($result['both_are_encrypted'] ?? false)
                        && ($result['payloads_are_distinct'] ?? false);
                },
            'rollback'    => function ($result) {
                    $ids = array_filter($result['ids'] ?? [], fn($id) => $id > 0);
                    if(!empty($ids)) {
                        Credential::ids($ids)->delete(true);
                    }
                    $credential_type_id = $result['credential_type_id'] ?? 0;
                    if($credential_type_id > 0) {
                        CredentialType::id($credential_type_id)->delete(true);
                    }
                }
        ],

    '6103' => [
            'description' => 'Credential onchange: selecting a credential type copies its secret template to the write-only input while the credential is in draft.',
            'arrange'     => function () {
                    $credential_type = CredentialType::create([
                            'code'            => 'credential_onchange_test_6103',
                            'description'     => 'Credential type used by the credential onchange integration test.',
                            'secret_template' => '{"token":""}'
                        ])
                        ->read(['id'])
                        ->first();

                    $credential = Credential::draft([
                            'name'               => 'Credential onchange draft test',
                            'credential_type_id' => $credential_type['id']
                        ])
                        ->read(['id', 'secret_input'])
                        ->first();

                    return [
                        'id'                   => $credential['id'] ?? 0,
                        'credential_type_id'   => $credential_type['id'] ?? 0,
                        'secret_template'      => '{"token":""}',
                        'default_secret_input' => $credential['secret_input'] ?? null
                    ];
                },
            'act'         => function ($fixtures) {
                    $result = eQual::run('do', 'core_model_onchange', [
                        'entity'  => Credential::class,
                        'id'      => $fixtures['id'],
                        'values'  => [
                            'secret_input' => $fixtures['default_secret_input']
                        ],
                        'changes' => [
                            'credential_type_id' => $fixtures['credential_type_id']
                        ]
                    ]);

                    return $fixtures + [
                        'secret_input' => $result['secret_input'] ?? null
                    ];
                },
            'assert'      => function ($result) {
                    return ($result['id'] ?? 0) > 0
                        && ($result['default_secret_input'] ?? null) === $result['secret_template']
                        && ($result['secret_input'] ?? null) === $result['secret_template'];
                },
            'rollback'    => function ($result) {
                    $id = $result['id'] ?? 0;
                    if($id > 0) {
                        Credential::id($id)->delete(true);
                    }
                    $credential_type_id = $result['credential_type_id'] ?? 0;
                    if($credential_type_id > 0) {
                        CredentialType::id($credential_type_id)->delete(true);
                    }
                }
        ],

    '6104' => [
            'description' => 'Credential onchange: selecting a credential type does not replace the secret outside the draft state.',
            'arrange'     => function () {
                    $credential_type = CredentialType::create([
                            'code'            => 'credential_onchange_test_6104',
                            'description'     => 'Credential type used by the credential onchange integration test.',
                            'secret_template' => '{"token":"replacement"}'
                        ])
                        ->read(['id'])
                        ->first();

                    $credential = Credential::draft([
                            'name'               => 'Credential onchange instance test',
                            'credential_type_id' => $credential_type['id']
                        ])
                        ->update([
                            'secret_input' => '{"token":"existing"}'
                        ])
                        ->read(['id'])
                        ->first();

                    return [
                        'id'                 => $credential['id'] ?? 0,
                        'credential_type_id' => $credential_type['id'] ?? 0
                    ];
                },
            'act'         => function ($fixtures) {
                    $result = eQual::run('do', 'core_model_onchange', [
                        'entity'  => Credential::class,
                        'id'      => $fixtures['id'],
                        'changes' => [
                            'credential_type_id' => $fixtures['credential_type_id']
                        ]
                    ]);

                    return $fixtures + [
                        'secret_input_was_replaced' => array_key_exists('secret_input', $result)
                    ];
                },
            'assert'      => function ($result) {
                    return ($result['id'] ?? 0) > 0
                        && !($result['secret_input_was_replaced'] ?? true);
                },
            'rollback'    => function ($result) {
                    $id = $result['id'] ?? 0;
                    if($id > 0) {
                        Credential::id($id)->delete(true);
                    }
                    $credential_type_id = $result['credential_type_id'] ?? 0;
                    if($credential_type_id > 0) {
                        CredentialType::id($credential_type_id)->delete(true);
                    }
                }
        ],

    '6105' => [
            'description' => 'Credential secret input: the first draft value is stored as the secret and is no longer exposed through the input.',
            'arrange'     => function () {
                    $credential_type = CredentialType::create([
                            'code'            => 'credential_secret_input_test_6105',
                            'description'     => 'Credential type used by the credential secret input integration test.',
                            'secret_template' => '{"token":""}'
                        ])
                        ->read(['id'])
                        ->first();

                    $credential = Credential::draft([
                            'name'               => 'Credential secret input draft test',
                            'credential_type_id' => $credential_type['id']
                        ])
                        ->read(['id'])
                        ->first();

                    return [
                        'id'                 => $credential['id'] ?? 0,
                        'credential_type_id' => $credential_type['id'] ?? 0,
                        'secret'             => '{"token":"stored"}'
                    ];
                },
            'act'         => function ($fixtures) {
                    Credential::id($fixtures['id'])->update([
                        'secret_input' => $fixtures['secret']
                    ]);

                    $second_update_rejected = false;
                    try {
                        Credential::id($fixtures['id'])->update([
                            'secret_input' => '{"token":"replacement"}'
                        ]);
                    }
                    catch(Exception $e) {
                        $second_update_rejected = strpos($e->getMessage(), 'secret_already_defined') !== false;
                    }

                    $credential = Credential::id($fixtures['id'])
                        ->read(['state', 'secret', 'secret_input'])
                        ->first();

                    return $fixtures + [
                        'state'                  => $credential['state'] ?? null,
                        'stored_secret'          => $credential['secret'] ?? null,
                        'secret_input'           => $credential['secret_input'] ?? null,
                        'second_update_rejected' => $second_update_rejected
                    ];
                },
            'assert'      => function ($result) {
                    return ($result['id'] ?? 0) > 0
                        && ($result['state'] ?? null) === 'instance'
                        && ($result['stored_secret'] ?? null) === $result['secret']
                        && is_null($result['secret_input'] ?? null)
                        && ($result['second_update_rejected'] ?? false);
                },
            'rollback'    => function ($result) {
                    $id = $result['id'] ?? 0;
                    if($id > 0) {
                        Credential::id($id)->delete(true);
                    }
                    $credential_type_id = $result['credential_type_id'] ?? 0;
                    if($credential_type_id > 0) {
                        CredentialType::id($credential_type_id)->delete(true);
                    }
                }
        ],

    '6106' => [
            'description' => 'Credential secret input: an instance keeps the input null and stores only the encrypted secret payload.',
            'arrange'     => function () {
                    if(
                        !function_exists('sodium_crypto_secretbox')
                        || !defined('CIPHER_KEY')
                        || strlen((string) constant('CIPHER_KEY')) === 0
                    ) {
                        return [
                            'id'          => 0,
                            'unavailable' => true
                        ];
                    }

                    $suffix = bin2hex(random_bytes(4));
                    $credential_type = CredentialType::create([
                            'code'            => "credential_secret_input_test_6106_{$suffix}",
                            'description'     => 'Credential type used by the credential instance secret integration test.',
                            'secret_template' => '{"token":""}'
                        ])
                        ->read(['id'])
                        ->first();

                    $credential = Credential::draft([
                            'name'               => 'Credential instance secret test',
                            'credential_type_id' => $credential_type['id']
                        ])
                        ->read(['id'])
                        ->first();

                    return [
                        'id'                 => $credential['id'] ?? 0,
                        'credential_type_id' => $credential_type['id'] ?? 0,
                        'secret'             => '{"token":"instance-secret"}',
                        'unavailable'        => false
                    ];
                },
            'act'         => function ($fixtures) {
                    if($fixtures['unavailable']) {
                        return $fixtures;
                    }

                    Credential::id($fixtures['id'])->update([
                        'secret_input' => $fixtures['secret']
                    ]);

                    $instance_input_rejected = false;
                    try {
                        Credential::id($fixtures['id'])->update([
                            'secret_input' => '{"token":"replacement"}'
                        ]);
                    }
                    catch(Exception $e) {
                        $instance_input_rejected = strpos($e->getMessage(), 'secret_already_defined') !== false;
                    }

                    $credential = Credential::id($fixtures['id'])
                        ->read(['state', 'secret', 'secret_input'])
                        ->first();

                    ['db' => $db] = eQual::inject(['db']);
                    $stored_records = $db->getRecords(
                        Credential::getModelTable(),
                        ['state', 'secret', 'secret_input'],
                        [$fixtures['id']]
                    );
                    $stored_credential = $db->fetchArray($stored_records);

                    return $fixtures + [
                        'state'                   => $credential['state'] ?? null,
                        'loaded_secret'           => $credential['secret'] ?? null,
                        'loaded_secret_input'     => $credential['secret_input'] ?? null,
                        'stored_state'            => $stored_credential['state'] ?? null,
                        'stored_secret'           => $stored_credential['secret'] ?? null,
                        'stored_secret_input'     => $stored_credential['secret_input'] ?? null,
                        'instance_input_rejected' => $instance_input_rejected
                    ];
                },
            'assert'      => function ($result) {
                    $stored_secret = $result['stored_secret'] ?? null;

                    return !$result['unavailable']
                        && ($result['id'] ?? 0) > 0
                        && ($result['state'] ?? null) === 'instance'
                        && ($result['stored_state'] ?? null) === 'instance'
                        && ($result['loaded_secret'] ?? null) === $result['secret']
                        && is_null($result['loaded_secret_input'] ?? null)
                        && is_null($result['stored_secret_input'] ?? null)
                        && ($result['instance_input_rejected'] ?? false)
                        && is_string($stored_secret)
                        && strpos($stored_secret, '$eq$1$') === 0
                        && strpos($stored_secret, $result['secret']) === false;
                },
            'rollback'    => function ($result) {
                    $id = $result['id'] ?? 0;
                    if($id > 0) {
                        Credential::id($id)->delete(true);
                    }
                    $credential_type_id = $result['credential_type_id'] ?? 0;
                    if($credential_type_id > 0) {
                        CredentialType::id($credential_type_id)->delete(true);
                    }
                }
        ]
];
