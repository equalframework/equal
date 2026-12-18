<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/
use equal\orm\Field;

$providers = eQual::inject(['context', 'orm', 'auth', 'access', 'validate']);

$tests = [
    '0101' => [
            'description'       =>  "",
            'act'               =>  function () {
                    $field = new Field([
                            'type'          => 'string',
                            'selection'     => ['a', 'b', 'c']
                        ],
                        'test1');
                    return $field;
                },
            'assert'            =>  function($field) use($providers) {
                    $issues = $providers['validate']->checkConstraints($field, 'd');
                    return (isset($issues['invalid_choice']) && $issues['invalid_choice'] == 'Value is not amongst selection choices.');
                }
        ],
    '0102' => [
            'description'       =>  "",
            'act'               =>  function () {
                    $field = new Field([
                            'type'          => 'string',
                            'selection'     => ['a', 'b', 'c']
                        ],
                        'test2');
                    return $field;
                },
            'assert'            =>  function($field) use($providers) {
                    $issues = $providers['validate']->checkConstraints($field, 'b');
                    return empty($issues);
                }
        ],
    '0103' => [
            'description'       =>  "",
            'act'               =>  function () {
                    $field = new Field([
                        'type'          => 'integer'
                        ],
                        'test3');
                    return $field;
                },
            'assert'            =>  function($field) use($providers) {
                    $issues = $providers['validate']->checkConstraints($field, 10.5);
                    return !(empty($issues));
                }
        ],
    '0104' => [
            'description'       =>  "Testing valid value for selection map on integer.",
            'act'               =>  function () {
                    $field = new Field([
                            'type'          => 'integer',
                            'selection'     => [ 1 => 'a', 2 => 'b', 3 => 'c']
                        ],
                        'test4');
                    return $field;
                },
            'assert'            =>  function($field) use($providers) {
                    $issues = $providers['validate']->checkConstraints($field, 3);
                    return empty($issues);
                }
        ],
    '0105' => [
            'description'       =>  "Testing valid value on selection map on string.",
            'act'               =>  function () {
                    $field = new Field([
                            'type'          => 'string',
                            'selection'     => ['a' => 'Hay', 'b' => 'Bee', 'c' => 'See']
                        ],
                        'test2');
                    return $field;
                },
            'assert'            =>  function($field) use($providers) {
                    $issues = $providers['validate']->checkConstraints($field, 'b');
                    return empty($issues);
                }
        ],
    '0201' => [
        'description' => 'Field maps ORM result types to adapter content types and preserves unmapped types.',
        'act' => static fn() => array_map(
            static fn($type) => (new Field(['type' => $type]))->getContentType(),
            ['boolean', 'integer', 'float', 'string', 'date', 'datetime', 'time', 'binary', 'file', 'many2one', 'one2many', 'many2many', 'array', 'custom']
        ),
        'assert' => static fn($types) => $types === [
            'number/boolean', 'number/integer', 'number/real', 'text/plain', 'date/plain', 'date/datetime', 'time/plain',
            'binary/plain', 'binary/plain', 'number/natural', 'array', 'array', 'array', 'custom'
        ]
    ],
    '0202' => [
        'description' => 'Field uses the computed result type for its content type and caches an explicit usage.',
        'act' => static function() {
            $computed = new Field(['type' => 'computed', 'result_type' => 'string', 'usage' => 'text/plain:12'], 'display_name');
            $ordinary = new Field(['type' => 'datetime'], 'modified');
            $usage = $computed->getUsage();
            return [
                (string) $computed, $computed->getContentType(), $usage->getName(), $usage->getLength(),
                $usage === $computed->getUsage(), $ordinary->getDescriptor()['result_type'], $ordinary->getUsage()->getName()
            ];
        },
        'assert' => static fn($values) => $values === ['display_name', 'text/plain', 'text/plain:12', 12, true, 'datetime', 'date/time']
    ],
    '0203' => [
        'description' => 'Field qualifies relative relation names using the supplied package.',
        'act' => static function() {
            $local = new Field(['type' => 'many2one', 'foreign_object' => 'catalog\Item'], 'item_id', '', 'core');
            $qualified = new Field(['type' => 'computed', 'result_type' => 'one2many', 'foreign_object' => 'core\catalog\Item'], 'items_ids', '', 'core');
            $unscoped = new Field(['type' => 'many2many', 'foreign_object' => 'catalog\Item'], 'items_ids');
            return [
                $local->getDescriptor()['foreign_object'],
                $qualified->getDescriptor()['foreign_object'],
                $qualified->getContentType(),
                $unscoped->getDescriptor()['foreign_object']
            ];
        },
        'assert' => static fn($values) => $values === ['core\catalog\Item', 'core\catalog\Item', 'array', 'catalog\Item']
    ],
    '0204' => [
        'description' => 'Field combines usage limits with strict selection, required value and pattern constraints.',
        'act' => static function() {
            $field = new Field([
                'type' => 'string',
                'usage' => 'text/plain:3',
                'selection' => ['A01' => 'Approved', 'B02' => 'Blocked'],
                'required' => true,
                'pattern' => '/^[A-Z][0-9]{2}\z/'
            ], 'code');
            $constraints = $field->getConstraints();
            $check = static fn($value) => array_keys(array_filter(
                $constraints,
                static fn($constraint) => !$constraint['function']($value)
            ));

            $optional = new Field(['type' => 'integer', 'selection' => [10 => 'Ten']], 'priority');
            $choice = $optional->getConstraints()['invalid_choice']['function'];
            return [
                $check('A01'), $check('Approved'), $check('Z99'), $check('a?'),
                $constraints['null_mandatory']['function'](null),
                $choice(10), $choice('10'), $choice(null)
            ];
        },
        'assert' => static fn($results) => $results === [
            [], ['size_exceeded', 'pattern_mismatch'], ['invalid_choice'], ['invalid_choice', 'pattern_mismatch'],
            false, true, false, true
        ]
    ],
    '0205' => [
        'description' => 'Field reports a computed descriptor without a result type.',
        'act' => static function() {
            $messages = [];
            set_error_handler(static function($level, $message) use (&$messages) {
                $messages[] = $message;
                return true;
            }, E_USER_WARNING);
            try {
                $field = new Field(['type' => 'computed'], 'missing_type');
                return [$messages, $field->getDescriptor()['result_type']];
            }
            finally {
                restore_error_handler();
            }
        },
        'assert' => static fn($values) => count($values[0]) === 1
            && str_contains($values[0][0], 'missing result_type for computed field')
            && $values[1] === 'computed'
    ],
];
