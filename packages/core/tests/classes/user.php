<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use core\security\factor\Password;
use core\User;

$deleteUserByLogin = static function(string $login): void {
    $user_ids = User::search([
        ['login', '=', $login],
        ['state', 'in', ['draft', 'instance']]
    ])->ids();
    if(!count($user_ids)) {
        return;
    }

    Password::search([
        ['user_id', 'in', $user_ids],
        ['state', 'in', ['draft', 'instance']]
    ])->delete(true);
    User::ids($user_ids)->delete(true);
};

$readPasswordFactors = static function(int $user_id): array {
    return Password::search([
            ['user_id', '=', $user_id],
            ['state', 'in', ['draft', 'instance']]
        ])
        ->read(['id', 'state', 'status', 'password_hash'])
        ->toArray();
};

$tests = [

    '6001' => [
            'description' => 'User password: creating an instance creates an active instance password factor.',
            'arrange'     => function() use($deleteUserByLogin) {
                    $fixture = [
                        'login'    => 'user-password-create-instance@example.com',
                        'password' => 'Create-instance-password-6001'
                    ];
                    $deleteUserByLogin($fixture['login']);

                    return $fixture;
                },
            'act'         => function($fixture) use($readPasswordFactors) {
                    $user = User::create([
                            'login'    => $fixture['login'],
                            'password' => $fixture['password']
                        ])
                        ->read(['id', 'state', 'password'])
                        ->first();

                    return $fixture + [
                        'user_id'       => $user['id'],
                        'user_state'    => $user['state'],
                        'password_hash' => $user['password'],
                        'factors'       => $readPasswordFactors($user['id'])
                    ];
                },
            'assert'      => function($result) {
                    $factor = $result['factors'][0] ?? [];

                    return ($result['user_state'] ?? null) === 'instance'
                        && count($result['factors'] ?? []) === 1
                        && ($factor['state'] ?? null) === 'instance'
                        && ($factor['status'] ?? null) === 'active'
                        && password_verify($result['password'], $factor['password_hash'] ?? '')
                        && password_verify($result['password'], $result['password_hash'] ?? '');
                },
            'rollback'    => function($result) use($deleteUserByLogin) {
                    $deleteUserByLogin($result['login'] ?? 'user-password-create-instance@example.com');
                }
        ],

    '6002' => [
            'description' => 'User password: creating a draft creates an active draft password factor.',
            'arrange'     => function() use($deleteUserByLogin) {
                    $fixture = [
                        'login'    => 'user-password-create-draft@example.com',
                        'password' => 'Create-draft-password-6002'
                    ];
                    $deleteUserByLogin($fixture['login']);

                    return $fixture;
                },
            'act'         => function($fixture) use($readPasswordFactors) {
                    $user = User::create([
                            'state'    => 'draft',
                            'login'    => $fixture['login'],
                            'password' => $fixture['password']
                        ])
                        ->read(['id', 'state', 'password'])
                        ->first();

                    return $fixture + [
                        'user_id'    => $user['id'],
                        'user_state' => $user['state'],
                        'factors'    => $readPasswordFactors($user['id'])
                    ];
                },
            'assert'      => function($result) {
                    $factor = $result['factors'][0] ?? [];

                    return ($result['user_state'] ?? null) === 'draft'
                        && count($result['factors'] ?? []) === 1
                        && ($factor['state'] ?? null) === 'draft'
                        && ($factor['status'] ?? null) === 'active'
                        && password_verify($result['password'], $factor['password_hash'] ?? '');
                },
            'rollback'    => function($result) use($deleteUserByLogin) {
                    $deleteUserByLogin($result['login'] ?? 'user-password-create-draft@example.com');
                }
        ],

    '6003' => [
            'description' => 'User password: instantiating a draft also instantiates its chosen password factor.',
            'arrange'     => function() use($deleteUserByLogin, $readPasswordFactors) {
                    $fixture = [
                        'login'    => 'user-password-instantiate@example.com',
                        'password' => 'Instantiate-password-6003'
                    ];
                    $deleteUserByLogin($fixture['login']);

                    $user = User::create([
                            'state'    => 'draft',
                            'login'    => $fixture['login'],
                            'password' => $fixture['password']
                        ])
                        ->read(['id', 'state'])
                        ->first();
                    $factor = $readPasswordFactors($user['id'])[0] ?? [];

                    return $fixture + [
                        'user_id'          => $user['id'],
                        'user_state'       => $user['state'],
                        'factor_id'        => $factor['id'] ?? 0,
                        'factor_state'     => $factor['state'] ?? null,
                        'factor_hash'      => $factor['password_hash'] ?? null
                    ];
                },
            'act'         => function($fixture) use($readPasswordFactors) {
                    $user = User::id($fixture['user_id'])
                        ->instantiate()
                        ->read(['id', 'state', 'password'])
                        ->first();

                    return $fixture + [
                        'instantiated_user_state'    => $user['state'],
                        'instantiated_password_hash' => $user['password'],
                        'factors'                    => $readPasswordFactors($fixture['user_id'])
                    ];
                },
            'assert'      => function($result) {
                    $factor = $result['factors'][0] ?? [];

                    return ($result['user_state'] ?? null) === 'draft'
                        && ($result['factor_state'] ?? null) === 'draft'
                        && password_verify($result['password'], $result['factor_hash'] ?? '')
                        && ($result['instantiated_user_state'] ?? null) === 'instance'
                        && count($result['factors'] ?? []) === 1
                        && ($factor['id'] ?? 0) === ($result['factor_id'] ?? -1)
                        && ($factor['state'] ?? null) === 'instance'
                        && ($factor['status'] ?? null) === 'active'
                        && password_verify($result['password'], $factor['password_hash'] ?? '')
                        && password_verify($result['password'], $result['instantiated_password_hash'] ?? '');
                },
            'rollback'    => function($result) use($deleteUserByLogin) {
                    $deleteUserByLogin($result['login'] ?? 'user-password-instantiate@example.com');
                }
        ],

    '6004' => [
            'description' => 'User password: updating an instance revokes the previous factor and activates the replacement.',
            'arrange'     => function() use($deleteUserByLogin, $readPasswordFactors) {
                    $fixture = [
                        'login'        => 'user-password-update-instance@example.com',
                        'old_password' => 'Old-instance-password-6004',
                        'new_password' => 'New-instance-password-6004'
                    ];
                    $deleteUserByLogin($fixture['login']);

                    $user = User::create([
                            'login'    => $fixture['login'],
                            'password' => $fixture['old_password']
                        ])
                        ->read(['id'])
                        ->first();
                    $factor = $readPasswordFactors($user['id'])[0] ?? [];

                    return $fixture + [
                        'user_id'       => $user['id'],
                        'old_factor_id' => $factor['id'] ?? 0,
                        'old_hash'      => $factor['password_hash'] ?? null
                    ];
                },
            'act'         => function($fixture) use($readPasswordFactors) {
                    $user = User::id($fixture['user_id'])
                        ->update(['password' => $fixture['new_password']])
                        ->read(['id', 'state', 'password'])
                        ->first();

                    return $fixture + [
                        'user_state'    => $user['state'],
                        'password_hash' => $user['password'],
                        'factors'       => $readPasswordFactors($fixture['user_id'])
                    ];
                },
            'assert'      => function($result) {
                    $active_factors = array_values(array_filter(
                        $result['factors'] ?? [],
                        static fn($factor) => ($factor['status'] ?? null) === 'active'
                    ));
                    $revoked_factors = array_values(array_filter(
                        $result['factors'] ?? [],
                        static fn($factor) => ($factor['status'] ?? null) === 'revoked'
                    ));
                    $active_factor = $active_factors[0] ?? [];
                    $revoked_factor = $revoked_factors[0] ?? [];

                    return password_verify($result['old_password'], $result['old_hash'] ?? '')
                        && ($result['user_state'] ?? null) === 'instance'
                        && count($result['factors'] ?? []) === 2
                        && count($active_factors) === 1
                        && count($revoked_factors) === 1
                        && ($active_factor['state'] ?? null) === 'instance'
                        && password_verify($result['new_password'], $active_factor['password_hash'] ?? '')
                        && !password_verify($result['old_password'], $active_factor['password_hash'] ?? '')
                        && ($revoked_factor['id'] ?? 0) === ($result['old_factor_id'] ?? -1)
                        && password_verify($result['old_password'], $revoked_factor['password_hash'] ?? '')
                        && password_verify($result['new_password'], $result['password_hash'] ?? '');
                },
            'rollback'    => function($result) use($deleteUserByLogin) {
                    $deleteUserByLogin($result['login'] ?? 'user-password-update-instance@example.com');
                }
        ],

    '6005' => [
            'description' => 'User password: updating a draft replaces its password factor while preserving draft state.',
            'arrange'     => function() use($deleteUserByLogin, $readPasswordFactors) {
                    $fixture = [
                        'login'        => 'user-password-update-draft@example.com',
                        'old_password' => 'Old-draft-password-6005',
                        'new_password' => 'New-draft-password-6005'
                    ];
                    $deleteUserByLogin($fixture['login']);

                    $user = User::create([
                            'state'    => 'draft',
                            'login'    => $fixture['login'],
                            'password' => $fixture['old_password']
                        ])
                        ->read(['id'])
                        ->first();
                    $factor = $readPasswordFactors($user['id'])[0] ?? [];

                    return $fixture + [
                        'user_id'       => $user['id'],
                        'old_factor_id' => $factor['id'] ?? 0,
                        'old_hash'      => $factor['password_hash'] ?? null
                    ];
                },
            'act'         => function($fixture) use($readPasswordFactors) {
                    $user = User::id($fixture['user_id'])
                        ->update([
                            'state'    => 'draft',
                            'password' => $fixture['new_password']
                        ])
                        ->read(['id', 'state', 'password'])
                        ->first();

                    return $fixture + [
                        'user_state' => $user['state'],
                        'factors'    => $readPasswordFactors($fixture['user_id'])
                    ];
                },
            'assert'      => function($result) {
                    $factor = $result['factors'][0] ?? [];

                    return password_verify($result['old_password'], $result['old_hash'] ?? '')
                        && ($result['user_state'] ?? null) === 'draft'
                        && count($result['factors'] ?? []) === 1
                        && ($factor['id'] ?? 0) !== ($result['old_factor_id'] ?? 0)
                        && ($factor['state'] ?? null) === 'draft'
                        && ($factor['status'] ?? null) === 'active'
                        && password_verify($result['new_password'], $factor['password_hash'] ?? '')
                        && !password_verify($result['old_password'], $factor['password_hash'] ?? '');
                },
            'rollback'    => function($result) use($deleteUserByLogin) {
                    $deleteUserByLogin($result['login'] ?? 'user-password-update-draft@example.com');
                }
        ]
];
