<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/
namespace core;

use core\security\factor\Password;
use equal\orm\Collection;
use equal\orm\Model;

class User extends Model {

    public static function constants() {
        return ['USER_ACCOUNT_DISPLAYNAME', 'USER_ACCOUNT_VALIDATION'];
    }

    public static function getName() {
        return 'User';
    }

    public static function getDescription() {
        return 'A User object holds information and contact details about a specific user account.';
    }

    public static function getFlags(): int {
        return EQ_FLAG_SYSTEM;
    }

    public static function getColumns() {
        return [

            'name' => [
                'type'              => 'computed',
                'result_type'       => 'string',
                'function'          => 'calcName',
                'store'             => true,
                'instant'           => true,
                'description'       => 'Display name used to refer to the user.',
                'help'              => 'Depending on the configuration (@see `USER_ACCOUNT_DISPLAYNAME`), can be either the login, the first name, the fullname, or the nickname.'
            ],

            'login' => [
                'type'              => 'string',
                'usage'             => 'email',
                'required'          => true,
                'unique'            => true,
                'dependents'        => ['name']
            ],

            'username' => [
                'type'              => 'string',
                'unique'            => true,
                'dependents'        => ['name']
            ],

            'password' => [
                'type'              => 'computed',
                'result_type'       => 'string',
                'usage'             => 'password',
                'store'             => false,
                'function'          => 'calcPassword',
                'onupdate'          => 'onupdatePassword'
            ],

            'nickname' => [
                'type'              => 'alias',
                'alias'             => 'username'
            ],

            'firstname' => [
                'type'              => 'string',
                'dependents'        => ['fullname', 'name']
            ],

            'lastname' => [
                'type'              => 'string',
                'dependents'        => ['fullname', 'name'],
                'sensitive'         => true
            ],

            'fullname' => [
                'type'              => 'computed',
                'result_type'       => 'string',
                'function'          => 'calcFullname',
                'sensitive'         => true
            ],

            // #todo - add a distinct field for 'locale'

            'language' => [
                'type'              => 'string',
                'usage'             => 'locale',
                'default'           => function() { return defined('DEFAULT_LANG') ? constant('DEFAULT_LANG') : 'en'; },
                'description'       => "Preferred locale for user interfaces.",
            ],

            'validated' => [
                'type'              => 'boolean',
                'default'           => false,
                'description'       => 'Flag telling if the User account has been validated.',
                'help'              => "This fields is used at auth & signin to prevent non-validated user to log in."
            ],

            'groups_ids' => [
                'type'              => 'many2many',
                'foreign_object'    => 'core\Group',
                'foreign_field'     => 'users_ids',
                'rel_table'         => 'core_rel_group_user',
                'rel_foreign_key'   => 'group_id',
                'rel_local_key'     => 'user_id'
            ],

            'permissions_ids' => [
                'type'              => 'one2many',
                'foreign_object'    => 'core\Permission',
                'foreign_field'     => 'user_id'
            ],

            'setting_values_ids' => [
                'type'              => 'one2many',
                'foreign_object'    => 'core\setting\SettingValue',
                'foreign_field'     => 'user_id',
                'description'       => 'List of settings that relate to the user.'
            ],

            'passkeys_ids' => [
                'type'              => 'one2many',
                'foreign_object'    => 'core\security\factor\Passkey',
                'foreign_field'     => 'user_id',
                'domain'            => ['type', '=', 'passkey'],
                'description'       => 'List of passkeys owned by the user.'
            ],

            // application logic related status of the object
            'status' => [
                'type'              => 'string',
                // initial status
                'default'           => 'created',
                'selection'         => [
                    'created',
                    'validated',
                    'confirmed',
                    'suspended'
                ],
                'generation'        => 'generateStatus'
            ],

            'allow_auth' => [
                'type'              => 'boolean',
                'description'       => 'Allows authentication by password, passkey, or email.',
                'help'              => "Defaults to true. If set to false, the user will only be able to access using manually generated access tokens.
                    This feature can be used to create Apps that can use the API but cannot authenticate from the UI.",
                'default'           => true
            ],

            'access_tokens_ids' => [
                'type'              => 'one2many',
                'foreign_object'    => 'core\security\AccessToken',
                'foreign_field'     => 'user_id',
                'description'       => 'List of access tokens owned by the user.'
            ],

        ];
    }

    public static function getWorkflow() {
        return [
            'created' => [
                'description' => 'The user account has been created but is not validated yet.',
                'icon' => 'person_add',
                'transitions' => [
                    'validation' => [
                        'description' => 'Update the user status based on the `validated` field.',
                        'help' => 'The `validated` field is set by a dedicated controller that handles email confirmation requests.',
                        'watch' => [
                            'validated',
                        ],
                        'onafter' => 'onafterValidate',
                        'domain' => [
                            'validated',
                            '=',
                            true,
                        ],
                        'status' => 'validated',
                    ],
                ],
            ],
            'validated' => [
                'description' => 'The email address of the account has been confirmed.',
                'icon' => 'done',
                'transitions' => [
                    'suspension' => [
                        'description' => 'Set the user status as suspended.',
                        'status' => 'suspended',
                    ],
                    'confirmation' => [
                        'description' => 'Update the user status based on the `confirmed` field.',
                        'help' => 'The `confirmed` field is set by a dedicated controller that handles the account confirmation process (auto or manual).',
                        'domain' => [
                            'validated',
                            '=',
                            true,
                        ],
                        'status' => 'confirmed',
                    ],
                ],
            ],
            'confirmed' => [
                'description' => 'The account has been validated by the USER_ACCOUNT_VALIDATION policy, and the email address has been confirmed.',
                'icon' => 'check_circle',
                'transitions' => [
                    'suspension' => [
                        'description' => 'Set the user account as disabled (prevents signin).',
                        'status' => 'suspended',
                    ],
                ],
            ],
            'suspended' => [
                'icon' => 'hourglass_empty',
                'transitions' => [
                    'confirmation' => [
                        'description' => 'Re-enable the user account.',
                        'status' => 'confirmed',
                    ],
                ],
            ],
        ];
    }

    public static function getActions() {
        return [
            'update_password' => [
                'description'   => "Replace the user's password authentication factor.",
                'policies'      => ['password_updatable', 'password_valid'],
                'function'      => 'doUpdatePassword'
            ],
            'validate' => [
                'description'   => "Sets the validated flag to true.",
                'policies'      => [],
                'function'      => 'doValidate'
            ],
            'suspend' => [
                'description'   => "Suspend the user account by setting the validated flag to false.",
                'policies'      => [],
                'function'      => 'doSuspend'
            ]
        ];
    }

    public static function getPolicies(): array {
        return [
            'password_updatable' => [
                'description' => 'Checks that the current user can update the targeted user password.',
                'function'    => 'policyPasswordUpdatable'
            ],
            'password_valid' => [
                'description' => 'Checks that the new password is present and satisfies the password field constraints.',
                'function'    => 'policyPasswordValid'
            ]
        ];
    }

    protected static function policyPasswordUpdatable($self, $auth, $access): array {
        $ids = $self->ids();
        $user_id = $auth->userId();

        if($access->userHasContext($user_id, 'root', self::getType(), $ids)) {
            return [];
        }

        foreach($ids as $id) {
            if($access->userHasContext($user_id, 'creator', self::getType(), [$id])
                || $access->userHasContext($user_id, 'self', self::getType(), [$id])) {
                continue;
            }

            return [
                'user_id' => [
                    'password_update_not_allowed' => 'Only root, the creator, or the user themself can update this password.'
                ]
            ];
        }

        return [];
    }

    protected static function policyPasswordValid($values, $orm): array {
        if(!array_key_exists('password', $values)) {
            return [
                'password' => [
                    'missing_mandatory' => 'Missing mandatory parameter.'
                ]
            ];
        }

        if(!is_string($values['password'])) {
            return [
                'password' => [
                    'invalid_password' => 'Password must be a string.'
                ]
            ];
        }

        $model = $orm->getModel(self::getType());
        $field = $model->getField('password');
        $model_constraints = $model->getConstraints();
        $constraints = array_merge(
            $field->getConstraints(),
            $model_constraints['password'] ?? []
        );

        foreach($constraints as $error_id => $constraint) {
            if(!isset($constraint['function']) || !is_callable($constraint['function'])) {
                continue;
            }

            if(!call_user_func($constraint['function'], $values['password'], $values)) {
                return [
                    'password' => [
                        $error_id => $constraint['message'] ?? 'Invalid password.'
                    ]
                ];
            }
        }

        return [];
    }

    protected static function oncreate($self, $values) {
        if(!empty($values['password'])) {
            $self->read(['state']);
            foreach($self as $id => $user) {
                $password_values = ['password' => $values['password']];

                $state = $values['state'] ?? $user['state'];
                if($state === 'draft') {
                    $password_values['state'] = $state;
                }

                $self->do('update_password', $password_values);
            }
        }
    }

    protected static function onafterinstantiate($self) {
        foreach($self as $id => $user) {
            // un-draft previously created password, if any
            Password::search([
                ['user_id', '=', $id],
                ['state', '=', 'draft']
            ])
                ->update(['state' => 'instance']);
        }
    }

    protected static function onupdatePassword($self, $values): void {
        $self->read(['state']);
        foreach($self as $id => $user) {
            $password_values = ['password' => $values['password']];

            $state = $values['state'] ?? $user['state'];
            if($state === 'draft') {
                $password_values['state'] = $state;
            }

            self::id($id)->do('update_password', $password_values);
        }
    }

    protected static function doUpdatePassword($self, $values): void {
        $password_hash = self::computePasswordHash($values['password']);

        foreach($self as $id => $user) {
            if(($values['state'] ?? 'instance') === 'draft') {
                Password::search([
                    ['user_id', '=', $id],
                    ['state', '=', 'draft']
                ])
                    ->delete(true);

                // password set as instance by `onafterinstantiate`
                Password::create([
                    'state'         => 'draft',
                    'user_id'       => $id,
                    'password_hash' => $password_hash,
                    'label'         => 'Password'
                ]);
            }
            else {
                $old_passwords = Password::search([
                    ['user_id', '=', $id],
                    ['status', '=', 'active']
                ]);

                Password::create([
                    'user_id'       => $id,
                    'password_hash' => $password_hash,
                    'label'         => 'Password'
                ]);

                $old_passwords->transition('revoke');
            }
        }
    }

    /**
     * Force marking the validated flag as true, this might trigger the update of the status.
     */
    protected static function doValidate($self) {
        $self->update(['validated' => true]);
    }

    /**
     * Force a reset of the validated flag, which will prevent login, whatever the status.
     */
    protected static function doSuspend($self) {
        $self->update(['validated' => false]);
    }

    protected static function calcName($self) {
        $result = [];
        $mask = constant('USER_ACCOUNT_DISPLAYNAME');
        $self->read(['id', 'login', 'nickname', 'firstname', 'lastname', 'fullname']);
        foreach($self as $id => $user) {
            $parts = explode(' ', str_replace('-', ' ', $user['firstname'].' '.$user['lastname']));
            $initials = strtoupper(array_reduce($parts, function($c, $a) {return $c.substr($a, 0, 1);}, ''));
            $res = str_replace(['id', 'nickname', 'mail', 'firstname', 'lastname', 'initials'], [$id, $user['nickname'], $user['login'], $user['firstname'], $user['lastname'], $initials], $mask);
            // fallback to user ID
            $result[$id] = (strlen($res) > 0)?$res:$id;
        }
        return $result;
    }

    protected static function calcPassword($self) {
        $result = [];
        foreach($self as $id => $user) {
            $password = Password::search([
                ['user_id', '=', $id],
                ['status', '=', 'active']
            ])
                ->read(['password_hash'])
                ->first();

            if($password) {
                $result[$id] = $password['password_hash'];
            }
        }

        return $result;
    }

    /**
     * Compute the value of the fullname of the user (concatenate firstname and lastname).
     *
     * @param Collection $self An instance of a User collection.
     * @return array
     * @throws \Exception
     */
    protected static function calcFullname($self) {
        $result = [];
        $self->read(['firstname', 'lastname']);
        foreach($self as $id => $user) {
            $result[$id] =
                (($user['firstname'] && strlen($user['firstname'])) ? (ucfirst($user['firstname']).' ') : '')
                . mb_strtoupper($user['lastname'] ?? '');
        }
        return $result;
    }

    /**
     * Handler run after successful transition to 'validated' status
     *
     */
    public static function onafterValidate($orm, $ids) {
        // no manual validation required : confirm
        if(!constant('USER_ACCOUNT_VALIDATION')) {
            return $orm->transition(self::getType(), $ids, 'confirmation');
        }
    }

    /**
     * Handler for single object values change in UI.
     * This method does not imply an actual update of the model, but a potential one (not made yet) and is intended for front-end only.
     *
     * @param  array            $event      Associative array holding changed fields as keys, and their related new values.
     * @param  array            $values     Copy of the current (partial) state of the object.
     * @return array            Returns an associative array mapping fields with their resulting values.
     */
    public static function onchange($event, $values) {
        $result = [];

        if(isset($event['firstname']) || isset($event['lastname'])) {

            if(isset($event['firstname'])) {
                if(isset($event['lastname'])) {
                    $result['fullname'] = ucfirst($event['firstname']).' '.mb_strtoupper($event['lastname']);
                }
                else {
                    if(isset($values['lastname'])) {
                        $result['fullname'] = ucfirst($event['firstname']).' '.mb_strtoupper($values['lastname']);
                    }
                    else {
                        $result['fullname'] = mb_strtoupper($event['firstname']);
                    }
                }
            }
            else {
                if(isset($values['firstname'])) {
                    $result['fullname'] = ucfirst($values['firstname']).' '.mb_strtoupper($event['lastname']);
                }
                else {
                    $result['fullname'] = mb_strtoupper($event['lastname']);
                }
            }
        }

        return $result;
    }

    public static function getConstraints() {
        return [
            'username' =>  [
                'invalid_format' => [
                    'message'       => 'Username may only contain alphanumeric characters or single hyphens, and cannot begin or end with a hyphen.',
                    'function'      => function ($username, $values) {
                        return (bool) (preg_match('/^(?!-)[a-zA-Z0-9-]{1,20}(?<!-)$/u', $username));
                    }
                ]
            ]
        ];
    }

    public function getIndexes(): array {
        return [
            ['login'],
            ['username']
        ];
    }

    /**
     * Defines structural capabilities for User entities.
     *
     * User is a system entity: generic CRUD operations must remain restricted
     * because user records are part of the authentication and authorization model.
     *
     * The generic update operation is intentionally limited:
     * - root can update all technically modifiable fields;
     * - self can update only basic profile fields;
     * - sensitive fields such as groups, permissions, passkeys, validation state
     *   or status must be changed through dedicated controllers.
     *
     * Delete and manage operations are restricted to root.
     *
     * @return array<int, bool|array>
     */
    public static function getCapabilities(): array {
        return [
            EQ_R_CREATE => [
                'root' => true
            ],

            EQ_R_READ   => true,

            EQ_R_UPDATE => [
                'root'      => true,
                'creator'   => ['name', 'firstname', 'lastname', 'fullname', 'language', 'groups_ids'],
                'self'      => ['name', 'firstname', 'lastname', 'fullname', 'language']
            ],

            EQ_R_DELETE => [
                'root' => true
            ],

            EQ_R_MANAGE => [
                'root' => true
            ]
        ];
    }

    public static function generateStatus(): string {
        $statuses = array_keys(self::getWorkflow());

        return $statuses[mt_rand(0, count($statuses) - 1)];
    }

    /**
     * Filter method for password updates.
     * Make sure password is encrypted when stored to DB.
     * If not encrypted yet, password is hashed using CRYPT_BLOWFISH algorithm.
     * (This has to be done after password assign, in order to be able to validate the constraints set on password field.)
     *
     * @param   $om     Object  Instance of the ObjectManager Service
     * @param   $ids    array   List of User objects identifiers
     * @param   $lang   string  Language for multilang fields
     */
    private static function computePasswordHash($password) {
        $result = $password;
        if(substr($password, 0, 4) != '$2y$') {
            $result = password_hash($password, PASSWORD_BCRYPT);
        }
        return $result;
    }
}
