<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cedric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

namespace core\tests\fixtures\model_unique_keys {

    class EmptyUniqueKeysProbe extends \equal\orm\Model
    {
        public static function getColumns(): array {
            return [
                'label' => [
                    'type' => 'string'
                ]
            ];
        }
    }

    class FieldUniqueProbe extends \equal\orm\Model
    {
        public static function getColumns(): array {
            return [
                'email' => [
                    'type'   => 'string',
                    'unique' => true
                ],
                'label' => [
                    'type' => 'string'
                ]
            ];
        }
    }

    class CompositeUniqueProbe extends \equal\orm\Model
    {
        public static function getColumns(): array {
            return [
                'tenant_id' => [
                    'type' => 'integer'
                ],
                'code' => [
                    'type' => 'string'
                ]
            ];
        }

        public static function getUniqueKeys(): array {
            return [
                ['tenant_id', 'code']
            ];
        }
    }

    class CombinedUniqueProbe extends \equal\orm\Model
    {
        public static function getColumns(): array {
            return [
                'email' => [
                    'type'   => 'string',
                    'unique' => true
                ],
                'tenant_id' => [
                    'type' => 'integer'
                ],
                'code' => [
                    'type' => 'string'
                ]
            ];
        }

        public static function getUniqueKeys(): array {
            return [
                ['tenant_id', 'code'],
                ['email'],
                ['tenant_id', 'code']
            ];
        }
    }

    class ParentUniqueProbe extends \equal\orm\Model
    {
        public static function getColumns(): array {
            return [
                'parent_code' => [
                    'type'   => 'string',
                    'unique' => true
                ],
                'tenant_id' => [
                    'type' => 'integer'
                ],
                'code' => [
                    'type' => 'string'
                ]
            ];
        }

        public static function getUniqueKeys(): array {
            return [
                ['tenant_id', 'code']
            ];
        }
    }

    class ChildUniqueProbe extends ParentUniqueProbe
    {
        public static function getColumns(): array {
            return [
                'parent_code' => [
                    'type'   => 'string',
                    'unique' => false
                ],
                'child_code' => [
                    'type'   => 'string',
                    'unique' => true
                ]
            ];
        }
    }

    class CachedUniqueProbe extends \equal\orm\Model
    {
        private static $columns_calls = 0;
        private static $unique_keys_calls = 0;

        public static function getColumns(): array {
            ++self::$columns_calls;

            return [
                'email' => [
                    'type'   => 'string',
                    'unique' => true
                ],
                'tenant_id' => [
                    'type' => 'integer'
                ],
                'code' => [
                    'type' => 'string'
                ]
            ];
        }

        public static function getUniqueKeys(): array {
            ++self::$unique_keys_calls;

            return [
                ['tenant_id', 'code']
            ];
        }

        public static function getCallCounts(): array {
            return [
                'columns'    => self::$columns_calls,
                'uniqueKeys' => self::$unique_keys_calls
            ];
        }
    }
}

namespace {

    use core\Group;
    use core\setting\SettingValue;
    use core\tests\fixtures\model_unique_keys\CachedUniqueProbe;
    use core\tests\fixtures\model_unique_keys\ChildUniqueProbe;
    use core\tests\fixtures\model_unique_keys\CombinedUniqueProbe;
    use core\tests\fixtures\model_unique_keys\CompositeUniqueProbe;
    use core\tests\fixtures\model_unique_keys\EmptyUniqueKeysProbe;
    use core\tests\fixtures\model_unique_keys\FieldUniqueProbe;
    use equal\orm\Model;

    $tests = [

        '5501' => [
            'description' => 'Model unique keys: the base model and a model without declarations have no effective unique keys.',
            'act'         => function() {
                return [
                    'base'  => Model::getResultingUniqueKeys(),
                    'empty' => EmptyUniqueKeysProbe::getResultingUniqueKeys()
                ];
            },
            'assert'      => function($result) {
                return $result === [
                    'base'  => [],
                    'empty' => []
                ];
            }
        ],

        '5502' => [
            'description' => 'Model unique keys: a field unique attribute creates an effective single-field key.',
            'act'         => function() {
                return [
                    'declared'  => FieldUniqueProbe::getUniqueKeys(),
                    'resulting' => FieldUniqueProbe::getResultingUniqueKeys(),
                    'core'      => Group::getResultingUniqueKeys()
                ];
            },
            'assert'      => function($result) {
                return $result === [
                    'declared'  => [],
                    'resulting' => [['email']],
                    'core'      => [['name']]
                ];
            }
        ],

        '5503' => [
            'description' => 'Model unique keys: an explicit composite declaration is returned as an effective key.',
            'act'         => function() {
                return [
                    'declared'  => CompositeUniqueProbe::getUniqueKeys(),
                    'resulting' => CompositeUniqueProbe::getResultingUniqueKeys(),
                    'core'      => SettingValue::getResultingUniqueKeys()
                ];
            },
            'assert'      => function($result) {
                return $result === [
                    'declared'  => [['tenant_id', 'code']],
                    'resulting' => [['tenant_id', 'code']],
                    'core'      => [['setting_id', 'user_id']]
                ];
            }
        ],

        '5504' => [
            'description' => 'Model unique keys: explicit and field keys are aggregated and duplicate declarations are removed.',
            'act'         => function() {
                return CombinedUniqueProbe::getResultingUniqueKeys();
            },
            'assert'      => function($result) {
                return $result === [
                    ['tenant_id', 'code'],
                    ['email']
                ];
            }
        ],

        '5505' => [
            'description' => 'Model unique keys: child field overrides and inherited explicit keys are respected.',
            'act'         => function() {
                return ChildUniqueProbe::getResultingUniqueKeys();
            },
            'assert'      => function($result) {
                return $result === [
                    ['tenant_id', 'code'],
                    ['child_code']
                ];
            }
        ],

        '5506' => [
            'description' => 'Model unique keys: repeated resolution uses the per-model cache.',
            'act'         => function() {
                $first = CachedUniqueProbe::getResultingUniqueKeys();
                $second = CachedUniqueProbe::getResultingUniqueKeys();

                return [
                    'first'  => $first,
                    'second' => $second,
                    'calls'  => CachedUniqueProbe::getCallCounts()
                ];
            },
            'assert'      => function($result) {
                $expected_keys = [
                    ['tenant_id', 'code'],
                    ['email']
                ];

                return ($result['first'] ?? null) === $expected_keys
                    && ($result['second'] ?? null) === $expected_keys
                    && ($result['calls'] ?? null) === [
                        'columns'    => 1,
                        'uniqueKeys' => 1
                    ];
            }
        ],

        '5507' => [
            'description' => 'Model unique keys: core declarations pass the package class consistency validation.',
            'act'         => function() {
                return eQual::run('do', 'test_package_classes-consistency', [
                    'package'       => 'core',
                    'level'         => 'error',
                    'exit_on_error' => false
                ]);
            },
            'assert'      => function($result) {
                return ($result['errors'] ?? null) === 0;
            }
        ]
    ];
}
