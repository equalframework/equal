<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    All Rights Reserved, eQual framework, 2010-2026
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\data\DataConverter;
use equal\data\DataFormatter;
use equal\data\DataGenerator;
use equal\orm\Field;

$tests = [
    '1001' => [
        'description' => 'Convert decimal and binary size suffixes to integers.',
        'act'         => fn() => [
            DataConverter::convert('3KB', 'number'),
            DataConverter::convert('3KiB', 'number/natural'),
            DataConverter::convert('-2MiB', 'number/integer')
        ],
        'assert'      => fn($values) => $values === [3000, 3072, -2097152]
    ],
    '1002' => [
        'description' => 'Convert numeric strings and boolean tokens to integers.',
        'act'         => fn() => array_map(
            fn($value) => DataConverter::convert($value, 'number/integer'),
            ['-24', 'TRUE', 'false', 'NULL', null, '2XB']
        ),
        'assert'      => fn($values) => $values === [-24, 1, 0, null, null, null]
    ],
    '1003' => [
        'description' => 'Convert clock notation and unit suffixes to seconds.',
        'act'         => fn() => array_map(
            fn($value) => DataConverter::convert($value, 'time/duration'),
            ['01:02:03', '01:02', '45', '2h', '250ms']
        ),
        'assert'      => fn($values) => $values === [3723, 3720, 45, 7200, 0.25]
    ],
    '1004' => [
        'description' => 'Return null for missing or unrecognized durations.',
        'act'         => fn() => [
            DataConverter::convert(null, 'time'),
            DataConverter::convert('5x', 'time'),
            DataConverter::convert([], 'time')
        ],
        'assert'      => fn($values) => $values === [null, null, null]
    ],
    '1005' => [
        'description' => 'Pass through values when no conversion is defined for their usage.',
        'act'         => fn() => DataConverter::convert('0024', 'text/plain'),
        'assert'      => fn($value) => $value === '0024'
    ],
    '2001' => [
        'description' => 'Format a date with JavaScript-style tokens and literal separators.',
        'arrange'     => fn() => strtotime('2024-02-29 12:05:09'),
        'act'         => fn($timestamp) => DataFormatter::format($timestamp, 'date', 'dddd DD MMMM YYYY HH:mm:ss'),
        'assert'      => fn($value) => $value === 'Thursday 29 February 2024 12:05:09'
    ],
    '2002' => [
        'description' => 'Normalize IBANs and group them in blocks of four characters.',
        'act'         => fn() => [
            DataFormatter::format('be68-5390.0754 7034', 'uri/urn.iban'),
            DataFormatter::format('NL91ABNA0417164300', 'iban'),
            DataFormatter::format('DE89370400440532013000', 'iban'),
            DataFormatter::format('FR1420041010050500013M02606', 'iban'),
            DataFormatter::format('MT84MALT011000012345MTLCAST001S', 'iban')
        ],
        'assert'      => fn($values) => $values === [
            'BE68 5390 0754 7034',
            'NL91 ABNA 0417 1643 00',
            'DE89 3704 0044 0532 0130 00',
            'FR14 2004 1010 0505 0001 3M02 606',
            'MT84 MALT 0110 0001 2345 MTLC AST0 01S'
        ]
    ],
    '2003' => [
        'description' => 'Remove separators and uppercase a BIC.',
        'act'         => fn() => DataFormatter::format('gkcc-be.bb', 'bic'),
        'assert'      => fn($value) => $value === 'GKCCBEBB'
    ],
    '2004' => [
        'description' => 'Format structured payment references for their respective usages.',
        'act'         => fn() => [
            DataFormatter::format('123456789012', 'VCS'),
            DataFormatter::format('123456789012', 'scor'),
            DataFormatter::format('18539007547034', 'RF'),
            DataFormatter::format('1234567', 'RN')
        ],
        'assert'      => fn($values) => $values === [
            '+++123/4567/89012+++',
            '+++123/4567/89012+++',
            'RF18 5390 0754 7034',
            'RN12 34567'
        ]
    ],
    '2005' => [
        'description' => 'Format local and international phone notation while preserving short numbers.',
        'act'         => fn() => [
            DataFormatter::format('0033 1 23 45 67 89', 'phone'),
            DataFormatter::format('02 123 45 67', 'phone'),
            DataFormatter::format('112', 'phone')
        ],
        'assert'      => fn($values) => $values === ['+33 1 23 45 67 89', '0 212 34 56', '112']
    ],
    '2006' => [
        'description' => 'Pass through a value with no matching formatter.',
        'act'         => fn() => DataFormatter::format('Keep Me', 'text/plain'),
        'assert'      => fn($value) => $value === 'Keep Me'
    ],
    '3001' => [
        'description' => 'Use the explicit usage when generating a field value.',
        'act'         => fn() => DataGenerator::generateFromField('counter', [
            'type' => 'integer',
            'usage' => 'number/integer{7,7}',
            'default' => 3
        ]),
        'assert'      => fn($value) => $value === 7
    ],
    '3002' => [
        'description' => 'Generate selection values from lists and keys from labeled maps.',
        'act'         => fn() => [
            DataGenerator::generateFromField('status', ['type' => 'string', 'selection' => ['open', 'closed']]),
            DataGenerator::generateFromField('status', ['type' => 'string', 'selection' => ['open' => 'Open', 'closed' => 'Closed']])
        ],
        'assert'      => fn($values) => in_array($values[0], ['open', 'closed'], true)
            && in_array($values[1], ['open', 'closed'], true)
    ],
    '3003' => [
        'description' => 'Use the field default if the usage descriptor cannot be parsed.',
        'act'         => fn() => DataGenerator::generateFromField('status', [
            'type' => 'string',
            'usage' => '123',
            'default' => 'pending'
        ]),
        'assert'      => fn($value) => $value === 'pending'
    ],
    '3004' => [
        'description' => 'Generate primitive values from their field type.',
        'act'         => fn() => [
            DataGenerator::generateFromField('summary', ['type' => 'string']),
            DataGenerator::generateFromField('enabled', ['type' => 'boolean']),
            DataGenerator::generateFromField('count', ['type' => 'integer']),
            DataGenerator::generateFromField('ratio', ['type' => 'float']),
            DataGenerator::generateFromField('children_ids', ['type' => 'one2many'])
        ],
        'assert'      => fn($values) => is_string($values[0]) && strlen($values[0]) <= 255
            && is_bool($values[1]) && is_int($values[2]) && abs($values[2]) <= 999999999
            && is_float($values[3]) && round($values[3], 2) === $values[3]
            && $values[4] === null
    ],
    '3005' => [
        'description' => 'Generate a UUID with the version 4 and variant bits set.',
        'act'         => fn() => DataGenerator::generateFromField('uuid', ['type' => 'string']),
        'assert'      => fn($value) => preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value) === 1
    ],
    '3006' => [
        'description' => 'Include a four-digit postal code in a generated French address.',
        'act'         => fn() => DataGenerator::generateFromField('address', ['type' => 'string'], 'fr'),
        'assert'      => fn($value) => preg_match('/^.+, [0-9]{4} .+, .+$/Du', $value) === 1
    ],
    '3007' => [
        'description' => 'Generate hexadecimal text of the requested odd length.',
        'act'         => fn() => DataGenerator::hexadecimal(9),
        'assert'      => fn($value) => strlen($value) === 9 && ctype_xdigit($value)
    ],
    '3008' => [
        'description' => 'Generate an EAN-13 code with a valid check digit.',
        'act'         => fn() => DataGenerator::ean13(),
        'assert'      => function($value) {
            if(strlen($value) !== 13 || !ctype_digit($value)) {
                return false;
            }
            $sum = 0;
            foreach(str_split($value) as $index => $digit) {
                $sum += (int) $digit * ($index % 2 === 0 ? 1 : 3);
            }
            return $sum % 10 === 0;
        }
    ],
    '3009' => [
        'description' => 'Include a representable endpoint even when floating-point scaling rounds down.',
        'act'         => fn() => DataGenerator::realNumber(0.29, 0.29, 2),
        'assert'      => fn($value) => $value === 0.29
    ],
    '3010' => [
        'description' => 'Reject a range containing no number at the requested precision.',
        'act'         => function() {
            try {
                return DataGenerator::realNumber(0.291, 0.299, 2);
            }
            catch(InvalidArgumentException $exception) {
                return [$exception->getCode(), $exception->getMessage()];
            }
        },
        'assert'      => fn($value) => $value === [EQ_ERROR_INVALID_PARAM, 'invalid_numeric_range']
    ],
    '3011' => [
        'description' => 'Reject a negative decimal precision.',
        'act'         => function() {
            try {
                return DataGenerator::realNumber(0.0, 1.0, -1);
            }
            catch(InvalidArgumentException $exception) {
                return [$exception->getCode(), $exception->getMessage()];
            }
        },
        'assert'      => fn($value) => $value === [EQ_ERROR_INVALID_PARAM, 'invalid_numeric_precision']
    ],
    '3012' => [
        'description' => 'Generate only representable decimals inside a fractional range.',
        'act'         => fn() => DataGenerator::realNumber(0.201, 0.219, 2),
        'assert'      => fn($value) => $value === 0.21
    ],
    '3013' => [
        'description' => 'Generate valid email addresses for plain text and mailto URIs.',
        'act'         => fn() => [DataGenerator::email(), DataGenerator::urlMailto()],
        'assert'      => fn($values) => filter_var($values[0], FILTER_VALIDATE_EMAIL) !== false
            && str_starts_with($values[1], 'mailto:')
            && filter_var(substr($values[1], 7), FILTER_VALIDATE_EMAIL) !== false
    ],
    '3014' => [
        'description' => 'Generate a telephone URI with an international number.',
        'act'         => fn() => DataGenerator::urlTel(),
        'assert'      => fn($value) => preg_match('/^tel:\+[1-9][0-9]{8,14}$/D', $value) === 1
    ],
    '3015' => [
        'description' => 'Generate a 24-hour time with valid hours, minutes, and seconds.',
        'act'         => fn() => DataGenerator::time(),
        'assert'      => fn($value) => preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$/D', $value) === 1
    ],
    '3016' => [
        'description' => 'Use the requested scheme when generating an absolute URL.',
        'act'         => fn() => DataGenerator::url('https'),
        'assert'      => fn($value) => str_starts_with($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL) !== false
    ],
    '4001' => [
        'description' => 'Return field errors by constraint ID for every failed rule.',
        'arrange'     => fn() => new Field([
            'type' => 'string',
            'usage' => 'text/plain:3',
            'selection' => ['new' => 'New', 'old' => 'Old']
        ], 'status'),
        'act'         => function($field) {
            ['validate' => $validator] = eQual::inject(['validate']);

            return [
                $validator->checkConstraints($field, 'new'),
                $validator->checkConstraints($field, 'other')
            ];
        },
        'assert'      => fn($results) => $results[0] === [] && $results[1] === [
            'size_exceeded' => 'String exceeds usage length constraint.',
            'invalid_choice' => 'Value is not amongst selection choices.'
        ]
    ],
    '4002' => [
        'description' => 'Allow a null value when checking an optional field.',
        'arrange'     => fn() => new Field(['type' => 'string', 'usage' => 'text/plain:3'], 'status'),
        'act'         => function($field) {
            ['validate' => $validator] = eQual::inject(['validate']);

            return $validator->checkConstraints($field, null);
        },
        'assert'      => fn($errors) => $errors === []
    ],
    '4003' => [
        'description' => 'Validate legacy type aliases without coercing the value.',
        'act'         => function() {
            ['validate' => $validator] = eQual::inject(['validate']);
            $constraints = [['kind' => 'type', 'rule' => 'int']];

            return [$validator->validate(12, $constraints), $validator->validate('12', $constraints)];
        },
        'assert'      => fn($results) => $results === [true, false]
    ],
    '4004' => [
        'description' => 'Validate inclusive numeric limits in legacy constraints.',
        'act'         => function() {
            ['validate' => $validator] = eQual::inject(['validate']);
            $constraints = [['kind' => 'min', 'rule' => 2], ['kind' => 'max', 'rule' => 4]];

            return array_map(fn($value) => $validator->validate($value, $constraints), [1, 2, 4, 5]);
        },
        'assert'      => fn($results) => $results === [false, true, true, false]
    ],
    '4005' => [
        'description' => 'Match legacy selections using choices of the same type as the value.',
        'act'         => function() {
            ['validate' => $validator] = eQual::inject(['validate']);
            $constraints = [['kind' => 'selection', 'rule' => [1, '2']]];

            return array_map(fn($value) => $validator->validate($value, $constraints), [1, '1', 2, '2']);
        },
        'assert'      => fn($results) => $results === [true, false, false, true]
    ],
    '4006' => [
        'description' => 'Report an invalid legacy regex as a configuration error.',
        'act'         => function() {
            ['validate' => $validator] = eQual::inject(['validate']);
            try {
                return $validator->validate('ABC', [['kind' => 'regex', 'rule' => '^[A-Z]+$']]);
            }
            catch(Exception $exception) {
                return $exception->getCode();
            }
        },
        'assert'      => fn($code) => $code === EQ_ERROR_INVALID_CONFIG
    ],
    '4007' => [
        'description' => 'Accept matching values and reject nonmatching values for a valid regex.',
        'act'         => function() {
            ['validate' => $validator] = eQual::inject(['validate']);
            $constraints = [['kind' => 'regex', 'rule' => '/^[A-Z]+$/D']];

            return [$validator->validate('ABC', $constraints), $validator->validate('AbC', $constraints)];
        },
        'assert'      => fn($results) => $results === [true, false]
    ]
];
