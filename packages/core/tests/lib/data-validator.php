<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\data\DataValidator;

$tests = [
    '1001' => [
        'description' => 'Legacy usage rules validate locale tags, contact information, country and currency codes, and passwords.',
        'act' => static function() {
            $failures = [];
            foreach([
                ['language/iso-639', 'fr-BE', 'fr-ZZ'],
                ['language/iso-639:2', 'fr', 'fra'],
                ['language/iso-639:3', 'eng', 'en'],
                ['phone', '+32470123456', 'not a number'],
                ['email', 'test@example.com', 'test@example'],
                ['uri/url.tel', 'tel:+32470123456', '+32470123456'],
                ['uri/url.mailto', 'mailto:test@example.com', 'test@example.com'],
                ['currency/iso-4217.alpha', 'EUR', 'ZZZ'],
                ['currency/iso-4217.numeric', '840', 'USD'],
                ['country/iso-3166.numeric', '056', 'BE'],
                ['country/iso-3166:2', 'BE', 'BEL'],
                ['country/iso-3166:3', 'BEL', 'BE'],
                ['password', 'sample-phrase', 'short'],
                ['password/nist', 'Example1#', 'Example12']
            ] as [$usage, $valid, $invalid]) {
                $constraint = DataValidator::getConstraintFromUsage($usage);
                if($constraint['kind'] !== 'function' || !$constraint['rule']($valid, []) || $constraint['rule']($invalid, [])) {
                    $failures[] = $usage;
                }
            }
            return $failures;
        },
        'assert' => static fn($failures) => $failures === []
    ],
    '1002' => [
        'description' => 'Legacy usage descriptors enforce character, byte, digit and scale limits.',
        'act' => static function() {
            $failures = [];
            foreach([
                ['text/plain:2.4', 'éé', 'ééa'],
                ['text/plain:4.2', 'é', 'éé'],
                ['text/plain:2', 'ab', 'abc'],
                ['string/alpha', 'a', 'ab'],
                ['string/alpha:3', 'AbC', 'Ab2'],
                ['amount/money', '1.23', '1.234'],
                ['amount/money:3', '1.234', '1.2345'],
                ['numeric/integer', '-42', '1.5'],
                ['numeric/integer:2', '-42', '100'],
                ['numeric/real:5.2', '123.45', '1234.5'],
                ['numeric/hexadecimal', 'ABCD', 'XYZ'],
                ['numeric/hexadecimal:2', 'AF', 'ABC']
            ] as [$usage, $valid, $invalid]) {
                $rule = DataValidator::getConstraintFromUsage($usage)['rule'];
                if(!$rule($valid, []) || $rule($invalid, [])) {
                    $failures[] = $usage;
                }
            }
            $invalid_scale = DataValidator::getConstraintFromUsage('numeric/real:2.3')['rule'];
            $unknown = DataValidator::getConstraintFromUsage('unknown')['rule'];
            if($invalid_scale('1.23', []) !== false || $unknown('unrestricted', []) !== true) {
                $failures[] = 'invalid scale or unknown usage';
            }
            return $failures;
        },
        'assert' => static fn($failures) => $failures === []
    ],
    '1003' => [
        'description' => 'Legacy validation checks byte and item counts and keeps numeric membership type-aware.',
        'act' => static function() {
            $validator = DataValidator::getInstance();
            $limits = [['kind' => 'min', 'rule' => 2], ['kind' => 'max', 'rule' => 3]];
            $membership = [['kind' => 'in', 'rule' => [1.5, '2']]];
            return [
                $validator->validate('é', $limits),
                $validator->validate('abcd', $limits),
                $validator->validate([1], $limits),
                $validator->validate([1, 2, 3], $limits),
                $validator->validate([1, 2, 3, 4], $limits),
                $validator->validate(1.5, $membership),
                $validator->validate(2.0, $membership),
                $validator->validate('reserved', [['kind' => 'not in', 'rule' => 'reserved']]),
                $validator->validate(['name' => 'file.txt'], [['kind' => 'type', 'rule' => 'file']]),
                $validator->validate(12, [['kind' => 'type', 'rule' => 'file']])
            ];
        },
        'assert' => static fn($results) => $results === [true, false, false, true, false, true, false, false, true, false]
    ],
    '1004' => [
        'description' => 'Legacy validation reports invalid rule definitions as configuration errors.',
        'act' => static function() {
            $validator = DataValidator::getInstance();
            $results = [];
            foreach(['type' => 'unsupported', 'function' => 'missing_fixture_callback', 'min' => 'low', 'max' => 'high'] as $kind => $rule) {
                try {
                    $validator->validate(2, [['kind' => $kind, 'rule' => $rule]]);
                    $results[$kind] = null;
                }
                catch(Exception $e) {
                    $results[$kind] = $e->getCode();
                }
            }
            return $results;
        },
        'assert' => static fn($results) => $results === array_fill_keys(['type', 'function', 'min', 'max'], EQ_ERROR_INVALID_CONFIG)
    ]
];
