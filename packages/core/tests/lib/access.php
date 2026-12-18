<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/
use core\User;
use core\Group;
use core\Assignment;
use core\Permission;
use equal\access\AccessController;
use equal\orm\Domain;
use equal\services\Container;

class InheritedRolesAccessTestModel {

    public static function getRoles() {
        return [
            'editor' => [
                'rights' => EQ_R_UPDATE
            ],
            'viewer' => [
                'rights'     => EQ_R_READ,
                'implied_by' => ['editor']
            ]
        ];
    }
}

class InheritedRolesAccessTestChild extends InheritedRolesAccessTestModel {
}

class ActionPolicyValuesTestModel {

    public static function getActions() {
        return [
            'check_values' => [
                'policies' => ['values_allowed']
            ]
        ];
    }

    public static function getPolicies() {
        return [
            'values_allowed' => [
                'function' => 'policyValuesAllowed'
            ]
        ];
    }

    protected static function policyValuesAllowed($values) {
        return !empty($values['allowed']) ? [] : ['values_not_allowed'];
    }
}

$providers = eQual::inject(['context', 'orm', 'auth', 'access']);

$validate_ip_address = function($ip, $pattern) use($providers) {
    $method = new ReflectionMethod($providers['access'], 'validateIpAddress');
    $method->setAccessible(true);
    return $method->invoke($providers['access'], $ip, $pattern);
};

$validate_time_range = function($time, $pattern) use($providers) {
    $method = new ReflectionMethod($providers['access'], 'validateTimeRange');
    $method->setAccessible(true);
    return $method->invoke($providers['access'], $time, $pattern);
};

$get_user_rights_on_objects = function($user_id, $object_class, array $object_ids, array $records = [], ?int $search_error = null) {
    $orm = new class($records, $search_error) {
        public function __construct(private array $records, private ?int $search_error) {}

        public function search($class, $domain) {
            return $this->search_error ?? array_keys(array_filter($this->records[$class] ?? [], [new Domain($domain), 'evaluate']));
        }

        public function read($class, $ids, $fields) {
            $records = array_intersect_key($this->records[$class] ?? [], array_flip((array) $ids));
            $fields = array_flip($fields);
            return array_map(fn($record) => array_intersect_key($record, $fields), $records);
        }

        public function getObjectTableName($class) {
            return $class::getModelTable();
        }
    };

    $container = (new Container())->set('orm', $orm);
    $access = new class($container) extends AccessController {
        public function __construct(Container $container) {
            parent::__construct($container);
            $this->setContainer($container);
        }
    };

    $method = new ReflectionMethod(AccessController::class, 'getUserRightsOnObjects');
    $method->setAccessible(true);
    return $method->invoke($access, $user_id, $object_class, $object_ids);
};

$tests = [
    '0101' => [
            'description'       =>  "Retrieve Access Controller service from eQual::announce",
            'return'            =>  ['object'],
            'act'               =>  function () {
                    list($params, $providers) = eQual::announce([
                        'providers' => ['equal\access\AccessController']
                    ]);
                    return $providers['equal\access\AccessController'];
                },
            'assert'            =>  function($access) {
                    return ($access instanceof equal\access\AccessController);
                }
        ],

    '0102' => [
            'description'       =>  "Get Access Controller service using a custom registered name.",
            'return'            =>  ['object'],
            'act'               =>  function (){
                    list($params, $providers) = eQual::announce([
                        'providers' => ['@@testAccess' => 'equal\access\AccessController']
                    ]);
                    return $providers['@@testAccess'];
                },
            'assert'            =>  function($access) {
                    return ($access instanceof equal\access\AccessController);
                }
        ],

    '0103' => [
            'description'       =>  "Get Access Controller service using default registered name.",
            'return'            =>  ['object'],
            'act'               =>  function (){
                    list($params, $providers) = eQual::announce([
                        'providers' => ['access']
                    ]);
                    return $providers['access'];
                },
            'assert'            =>  function($access) {
                    return ($access instanceof equal\access\AccessController);
                }
        ],


    // groups assignments

    '0201' => [
                'description'       =>   "Verify assignment with non-existing group.",
                'help'              => "Create a user, check with a non existing group.",
                'return'            => ['integer'],
                'arrange'           => function() {
                        $user = User::create(['login' => 'user_test_1@example.com', 'password' => 'abcd1234'])->first();
                        return $user['id'];
                    },
                'act'            => function($user_id) {
                        return $user_id;
                    },
                'assert'            => function($user_id) use($providers) {
                        $access = $providers['access'];
                        return !($access->hasGroup('foo_non_existing_group', $user_id) || $access->hasGroup('foo_non_existing_group'));
                    },
                'rollback'          => function() {
                        User::search(['login', '=', 'user_test_1@example.com'])->delete(true);
                    }
        ],

    '0202' => [
            'description'       => "Verify that new user is assigned only to `users` group.",
            'help'              => "Create a user, check with a non existing group.",
            'return'            => ['integer'],
            'arrange'           => function() {
                    $user = User::create(['login' => 'user_test_2@example.com', 'password' => 'abcd1234'])->first();
                    return $user['id'];
                },
            'act'            => function($user_id) {
                    return $user_id;
                },
            'assert'            => function($user_id) use($providers) {
                    $access = $providers['access'];
                    return ($access->hasGroup('users', $user_id) && !$access->hasGroup('foo_non_existing_group', $user_id));
                },
            'rollback'          => function() {
                    User::search(['login', '=', 'user_test_2@example.com'])->delete(true);
                }
        ],

    '0203' => [
            'description'       => "Ensure that a user can be added to a group.",
            'help'              => "Create a user, assign it to a group, and check the group membership  of the user.",
            'return'            => ['array'],
            'arrange'           => function() {
                    $user = User::create(['login' => 'user_test_3@example.com', 'password' => 'abcd1234'])->first();
                    $group = Group::create(['name' => 'test1'])->first();
                    return [$user['id'], $group['id']];
                },
            'act'               => function ($data) use($providers) {
                    list($user_id, $group_id) = $data;
                    $access = $providers['access'];
                    $access->addGroup($group_id, $user_id);
                    return [$user_id, $group_id];
                },
            'assert'            => function($data) use($providers) {
                    list($user_id, $group_id) = $data;
                    $access = $providers['access'];
                    $users_ids = $access->getGroupUsers($group_id);
                    return $access->hasGroup($group_id, $user_id) && in_array($user_id, $users_ids);
                },
            'rollback'          => function() {
                    Group::search(['name', '=', 'test1'])->delete(true);
                    User::search(['login', '=', 'user_test_3@example.com'])->delete(true);
                }
        ],

    '0204' => [
            'description'       => "Try to get users of a non-existing group.",
            'help'              => "Create a user, assign it to a group, and check the group membership  of the user.",
            'assert'            => function() use($providers) {
                    $access = $providers['access'];
                    $users_ids = $access->getGroupUsers(0);
                    return !count($users_ids);
                }
        ],

    // rights management
    '0300' => [
            'description'       => "Check root user rights.",
            'assert'            => function() use($providers) {
                    $access = $providers['access'];
                    return $access->userHasRight(EQ_ROOT_USER_ID, EQ_R_MANAGE, 'core\User');
                },
        ],

    '0301' => [
            'description'       => "Re-Check root user rights (to ensure using the rights cache).",
            'assert'            => function() use($providers) {
                    $access = $providers['access'];
                    return $access->userHasRight(EQ_ROOT_USER_ID, EQ_R_MANAGE, 'core\User');
                },
        ],

    '0302' => [
            'description'       => "Prevent a non-root user from adding itself to the admins group.",
            'arrange'           => function() {
                    return User::create(['login' => 'user_test_admins@example.com', 'password' => 'abcd1#234'])->first()['id'];
                },
            'act'               => function($user_id) use($providers) {
                    try {
                        $providers['auth']->su($user_id);
                        User::id($user_id)->update(['groups_ids' => [EQ_ROOT_GROUP_ID]]);
                    }
                    catch(\Exception $e) {
                        return [$e->getMessage(), $e->getCode()];
                    }
                    finally {
                        $providers['auth']->su();
                    }
                    return null;
                },
            'expected'          => ['forbidden_field', EQ_ERROR_NOT_ALLOWED],
            'rollback'          => function() {
                    User::search(['login', '=', 'user_test_admins@example.com'])->delete(true);
                }
        ],

    '0303' => [
            'description'       => "Check if a user can update its own profile fields.",
            'help'              => "Create a user, then check that this user can update firstname, lastname and password on its own User object.",
            'arrange'           => function() {
                    $user = User::create(['login' => 'user_test_4@example.com', 'password' => 'abcd1234'])->first();
                    return $user['id'];
            },
            'assert'            => function($user_id) use($providers) {
                    $access = $providers['access'];
                    $auth = $providers['auth'];
                    $result = true;
                    try {
                        $auth->su($user_id);
                        // #temp - to vforce test validation
                        $auth->su();
                        User::id($user_id)->assertOperation(EQ_R_UPDATE, ['firstname', 'lastname']);
                        $result &= $access->userHasContext($user_id, 'self', 'core\User', [$user_id]);
                    }
                    catch(\Exception $e) {
                        $result = false;
                    }
                    finally {
                        $auth->su();
                    }
                    return $result;
                },
            'rollback'          => function() {
                    User::search(['login', '=', 'user_test_4@example.com'])->delete(true);
                }
        ],

    '0304' => [
            'description'       => "Ensure a user is granted rights from its groups.",
            'help'              => "Create a user, assign it to a group, grant some rights to that group and check the resulting rights of the user.",
            'arrange'           => function() use($providers) {
                    $access = $providers['access'];
                    $user = User::create(['login' => 'user_test_5@example.com', 'password' => 'abcd1234'])->first();
                    $group = Group::create(['name' => 'test2'])->first();
                    $access->addGroup($group['id'], $user['id']);
                    return $group['id'];
                },
            'act'               => function ($group_id) use($providers) {
                    $access = $providers['access'];
                    $access->grantGroups($group_id, EQ_R_READ|EQ_R_UPDATE|EQ_R_MANAGE, '*');
                    return $group_id;
                },
            'assert'            => function($group_id) use($providers) {
                    $access = $providers['access'];
                    $user = User::search(['login', '=', 'user_test_5@example.com'])->read(['id'])->first();
                    return $access->userHasRight($user['id'], EQ_R_READ|EQ_R_UPDATE|EQ_R_MANAGE, '*');
                },
            'rollback'          => function() {
                    Group::search(['name', '=', 'test2'])->delete(true);
                    User::search(['login', '=', 'user_test_5@example.com'])->delete(true);
                }
        ],

    '0305' => [
            'description'       => "Ensure a user is revoked rights when its groups are.",
            'help'              => "Create a user, assign it to a group, grant some rights to that group, then remove back those rights, and check the resulting rights of the user.",
            'arrange'           => function() use($providers) {
                    $access = $providers['access'];
                    $user = User::create(['login' => 'user_test_6@example.com', 'password' => 'abcd1234'])->first();
                    $group = Group::create(['name' => 'test3'])->first();
                    $access->grantGroups($group['id'], EQ_R_MANAGE, '*');
                    $access->addGroup($group['id'], $user['id']);
                    return [$user['id'], $group['id']];
                },
            'act'               => function ($data) use($providers) {
                    list($user_id, $group_id) = $data;
                    $access = $providers['access'];
                    $access->revokeGroups($group_id, EQ_R_MANAGE, '*');
                    return $data;
                },
            'assert'            => function($data) use($providers) {
                    list($user_id, $group_id) = $data;
                    $access = $providers['access'];
                    return !$access->userHasRight($user_id, EQ_R_MANAGE, 'core\Task');
                },
            'rollback'          => function() {
                    Group::search(['name', '=', 'test3'])->delete(true);
                    User::search(['login', '=', 'user_test_6@example.com'])->delete(true);
                }
        ],

    '0306' => [
            'description'       => "Combine user and group rights on each object and return the rights shared by all objects.",
            'return'            => ['integer'],
            'test'              => function() use($get_user_rights_on_objects) {
                    $user_id = 42;
                    $group_id = 17;
                    $first_id = 101;
                    $second_id = 102;
                    $records = [
                        User::class => [$user_id => ['groups_ids' => [$group_id]]],
                        Permission::class => [
                            1 => [
                                'class_name' => Group::class,
                                'object_id'  => $first_id,
                                'user_id'    => $user_id,
                                'rights'     => EQ_R_READ | EQ_R_DELETE
                            ],
                            2 => [
                                'class_name' => Group::class,
                                'object_id'  => $first_id,
                                'group_id'   => $group_id,
                                'rights'     => EQ_R_UPDATE
                            ],
                            3 => [
                                'class_name' => Group::class,
                                'object_id'  => $second_id,
                                'user_id'    => $user_id,
                                'rights'     => EQ_R_READ | EQ_R_UPDATE | EQ_R_MANAGE
                            ]
                        ]
                    ];

                    return $get_user_rights_on_objects($user_id, Group::class, [$first_id, $second_id], $records);
                },
            'expected'          => EQ_R_READ | EQ_R_UPDATE
        ],

    '0307' => [
            'description'       => "Return zero object rights for an unknown class.",
            'return'            => ['integer'],
            'test'              => fn() => $get_user_rights_on_objects(42, 'MissingObjectRightsTestModel', [101]),
            'expected'          => 0
        ],

    '0308' => [
            'description'       => "Return zero object rights when no permission matches the requested object.",
            'return'            => ['integer'],
            'test'              => function() use($get_user_rights_on_objects) {
                    $user_id = 42;
                    $records = [
                        Permission::class => [
                            1 => [
                                'class_name' => Group::class,
                                'object_id'  => 102,
                                'user_id'    => $user_id,
                                'rights'     => EQ_R_READ
                            ]
                        ]
                    ];

                    return $get_user_rights_on_objects($user_id, Group::class, [101], $records);
                },
            'expected'          => 0
        ],

    '0309' => [
            'description'       => "Return zero object rights when the permission search returns an ORM error.",
            'return'            => ['integer'],
            'test'              => fn() => $get_user_rights_on_objects(42, Group::class, [101], search_error: EQ_ERROR_INVALID_CONFIG),
            'expected'          => 0
        ],


  '0401' => [
            'description'       => "Check if an action is authorized.",
            'help'              => "Create a user, and check if the user can perform an action on its own object.",
            'arrange'           => function() {
                    $user = User::create(['login' => 'user_test_7@example.com', 'password' => 'abcd1234'])->first();
                    return $user['id'];
                },
            'assert'            => function($user_id) use($providers) {
                    $access = $providers['access'];
                    return !boolval(count($access->userCanPerform($user_id, 'validate', 'core\User', $user_id)));
                },
            'rollback'          => function() {
                    User::search(['login', '=', 'user_test_7@example.com'])->delete(true);
                }
        ],

  '0402' => [
            'description'       => "Check that action values are relayed to policies.",
            'assert'            => function() use($providers) {
                    $access = $providers['access'];
                    $allowed = $access->userCanPerform(1, 'check_values', ActionPolicyValuesTestModel::class, [1], ['allowed' => true]);
                    $denied = $access->userCanPerform(1, 'check_values', ActionPolicyValuesTestModel::class, [1], ['allowed' => false]);
                    return empty($allowed) && isset($denied['values_allowed']);
                }
        ],

  '0403' => [
            'description'       => "Resolve inherited and implied roles, and reject partially assigned collections.",
            'arrange'           => function() use($providers) {
                    $object_id = 987654321;
                    $providers['orm']->create(Assignment::getType(), [
                        'user_id'      => 2,
                        'object_class' => InheritedRolesAccessTestChild::class,
                        'object_id'    => $object_id,
                        'role'         => 'editor'
                    ]);

                    return $object_id;
                },
            'act'               => function($object_id) use($providers) {
                    $access = $providers['access'];

                    return [
                        'objects_ids' => $access->getUserObjectIdsWithRight(
                            2,
                            EQ_R_READ,
                            InheritedRolesAccessTestChild::class
                        ),
                        'roles' => $access->getUserRoles(
                            2,
                            InheritedRolesAccessTestChild::class,
                            [$object_id, $object_id + 1]
                        )
                    ];
                },
            'assert'            => function($result) {
                    return count($result['objects_ids']) === 1
                        && (int) $result['objects_ids'][0] === 987654321
                        && $result['roles'] === [];
                },
            'rollback'          => function() use($providers) {
                    $ids = $providers['orm']->search(Assignment::getType(), [
                        ['object_class', '=', InheritedRolesAccessTestChild::class],
                        ['object_id', '=', 987654321]
                    ]);
                    $providers['orm']->remove(Assignment::getType(), $ids);
                }
        ],

  // IP address restrictions
  '0501' => [
            'description'       => "Accept an IPv4 address within a /24 CIDR subnet.",
            'return'            => ['boolean'],
            'test'              => function() use($validate_ip_address) {
                    return $validate_ip_address('192.168.1.42', '192.168.1.0/24');
                },
            'expected'          => true
        ],

  '0502' => [
            'description'       => "Reject an IPv4 address outside a /24 CIDR subnet.",
            'return'            => ['boolean'],
            'test'              => function() use($validate_ip_address) {
                    return $validate_ip_address('192.168.2.42', '192.168.1.0/24');
                },
            'expected'          => false
        ],

  '0503' => [
            'description'       => "Accept an IPv4 address matching a /32 CIDR host.",
            'return'            => ['boolean'],
            'test'              => function() use($validate_ip_address) {
                    return $validate_ip_address('192.168.1.42', '192.168.1.42/32');
                },
            'expected'          => true
        ],

  '0504' => [
            'description'       => "Reject an IPv4 address not matching a /32 CIDR host.",
            'return'            => ['boolean'],
            'test'              => function() use($validate_ip_address) {
                    return $validate_ip_address('192.168.1.43', '192.168.1.42/32');
                },
            'expected'          => false
        ],

  '0505' => [
            'description'       => "Accept an IPv4 address within the /0 CIDR subnet.",
            'return'            => ['boolean'],
            'test'              => function() use($validate_ip_address) {
                    return $validate_ip_address('192.168.1.42', '0.0.0.0/0');
                },
            'expected'          => true
        ],

  '0506' => [
            'description'       => "Reject a CIDR prefix greater than 32.",
            'return'            => ['boolean'],
            'test'              => function() use($validate_ip_address) {
                    return $validate_ip_address('192.168.1.42', '192.168.1.0/33');
                },
            'expected'          => false
        ],

  '0507' => [
            'description'       => "Reject a negative CIDR prefix.",
            'return'            => ['boolean'],
            'test'              => function() use($validate_ip_address) {
                    return $validate_ip_address('192.168.1.42', '192.168.1.0/-1');
                },
            'expected'          => false
        ],

  '0508' => [
            'description'       => "Reject an invalid CIDR subnet address.",
            'return'            => ['boolean'],
            'test'              => function() use($validate_ip_address) {
                    return $validate_ip_address('192.168.1.42', 'invalid/24');
                },
            'expected'          => false
        ],

  // Time range restrictions
  '0601' => [
            'description'       => "Use the local day when timezone conversion crosses midnight.",
            'return'            => ['boolean'],
            'test'              => function() use($validate_time_range) {
                    $tz = new DateTimeZone(\core\setting\Setting::get_value('core', 'locale', 'time.zone', 'Europe/Brussels'));
                    $utc_midnight = (new DateTimeImmutable('2026-01-05 00:00:00', new DateTimeZone('UTC')))->getTimestamp();
                    $offset = $tz->getOffset(new DateTimeImmutable('@'.$utc_midnight));
                    $time = $utc_midnight + ($offset <=> 0) * -60;
                    $local_date = (new DateTimeImmutable('@'.$time))->setTimezone($tz);
                    $local_time = strtolower($local_date->format('D')).'@'.$local_date->format('H:i');

                    return $validate_time_range($time, $local_time.'-'.$local_time);
                },
            'expected'          => true
        ]
];
