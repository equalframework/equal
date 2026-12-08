<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use core\Group;
use core\Permission;
use equal\orm\ModelFactory;

$tests = [
    '1001' => [
        'description' => 'ModelFactory returns one record with the requested values and omits unrequested relations and system fields.',
        'act' => fn() => ModelFactory::create(Group::class, [
            'values' => ['name' => 'Factory group', 'description' => null]
        ]),
        'assert' => fn($record) => $record['name'] === 'Factory group'
            && array_key_exists('description', $record)
            && $record['description'] === null
            && !array_key_exists('id', $record)
            && !array_key_exists('users_ids', $record)
    ],
    '1002' => [
        'description' => 'ModelFactory honors a quantity range and cycles through sequences when duplicates are allowed.',
        'act' => fn() => array_column(ModelFactory::create(Group::class, [
            'qty' => [3, 3],
            'unique' => false,
            'sequences' => [['name' => 'First'], ['name' => 'Second']]
        ]), 'name'),
        'assert' => fn($names) => $names === ['First', 'Second', 'First']
    ],
    '1003' => [
        'description' => 'ModelFactory skips duplicate values for a unique field.',
        'act' => fn() => array_column(ModelFactory::create(Group::class, [
            'qty' => 3,
            'sequences' => [['name' => 'First'], ['name' => 'Second'], ['name' => 'First']]
        ]), 'name'),
        'assert' => fn($names) => $names === ['First', 'Second']
    ],
    '1004' => [
        'description' => 'ModelFactory wraps a generated one-to-many record in a list and a many-to-one record stays singular.',
        'act' => fn() => ModelFactory::create(Group::class, [
            'values' => ['name' => 'Outer group'],
            'relations' => [
                'permissions_ids' => [
                    'values' => ['class_name' => Permission::class],
                    'relations' => [
                        'group_id' => ['qty' => 2, 'values' => ['name' => 'Related group']]
                    ]
                ]
            ]
        ]),
        'assert' => fn($record) => count($record['permissions_ids']) === 1
            && $record['permissions_ids'][0]['class_name'] === Permission::class
            && $record['permissions_ids'][0]['group_id']['name'] === 'Related group'
            && !array_key_exists('rights_txt', $record['permissions_ids'][0])
            && !array_key_exists('name', $record['permissions_ids'][0])
    ],
    '1005' => [
        'description' => 'ModelFactory rejects invalid options with the corresponding error identifiers.',
        'act' => function() {
            $cases = [
                'invalid_option_qty' => ['qty' => [1, '2']],
                'invalid_option_unique' => ['unique' => 'yes'],
                'invalid_option_relations' => ['relations' => ['users_ids' => true]],
                'invalid_option_sequences_index_must_be_integer' => ['sequences' => ['first' => ['name' => 'First']]],
                'invalid_option_sequences_field_must_be_a_string' => ['sequences' => [['First']]],
                'invalid_option_sequences_not_expected_value' => ['values' => ['name' => ['First']]]
            ];
            $errors = [];
            foreach($cases as $expected => $options) {
                try {
                    ModelFactory::create(Group::class, $options);
                    $errors[] = $expected;
                }
                catch(Exception $e) {
                    if($e->getCode() !== EQ_ERROR_INVALID_PARAM || $e->getMessage() !== $expected) {
                        $errors[] = $expected;
                    }
                }
            }
            return $errors;
        },
        'assert' => fn($errors) => $errors === []
    ]
];
