<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\data\adapt\adapters\json\DataAdapterJsonText;
use equal\data\adapt\adapters\txt\DataAdapterTxtText;
use equal\orm\UsageFactory;
use equal\orm\usages\UsageScor;

$tests = [
    '1001' => [
        'description' => 'SCOR normalization produces compact references and preserves null and non-string values.',
        'act' => static function() {
            $failures = [];
            foreach([
                ['iso', "\trf47\u{00A0}abc1 23\r\n", 'RF47ABC123'],
                ['bba', '+++001/2345/67803+++', '001234567803'],
                ['cur', "2\u{202F}7123 4567", '271234567']
            ] as [$subtype, $input, $compact]) {
                $usage = UsageFactory::create("scor/{$subtype}");
                $actual = $usage->normalize($input);
                if($actual !== $compact || $usage->normalize($actual) !== $compact
                    || $usage->normalize(null) !== null || $usage->normalize(123) !== 123) {
                    $failures[$subtype] = $actual;
                }
            }
            return $failures;
        },
        'assert' => static fn($failures) => $failures === []
    ],
    '1002' => [
        'description' => 'SCOR without a supported subtype leaves values unchanged and supplies no constraints or generated value.',
        'act' => static function() {
            $failures = [];
            foreach(['scor', 'scor/unknown'] as $descriptor) {
                $usage = UsageFactory::create($descriptor);
                if(!$usage instanceof UsageScor || $usage->getLength() !== 0 || $usage->getConstraints() !== []
                    || $usage->normalize(' rf47 abc123 ') !== ' rf47 abc123 ' || $usage->generateRandomValue() !== null) {
                    $failures[] = $descriptor;
                }
            }
            return $failures;
        },
        'assert' => static fn($failures) => $failures === []
    ],
    '1003' => [
        'description' => 'SCOR generation returns a valid compact reference within the configured length, or null when it cannot fit.',
        'act' => static function() {
            $failures = [];
            foreach([
                ['scor/iso', 25, 25],
                ['scor/iso:5', 5, 5],
                ['scor/iso:4', 4, null],
                ['scor/bba', 12, 12],
                ['scor/bba:11', 11, null],
                ['scor/cur', 16, 16],
                ['scor/cur:15', 15, 14],
                ['scor/cur:9', 9, 9],
                ['scor/cur:8', 8, 7],
                ['scor/cur:6', 6, null]
            ] as [$descriptor, $limit, $length]) {
                $usage = UsageFactory::create($descriptor);
                $value = $usage->generateRandomValue();
                $check = $usage->getConstraints()['invalid_scor']['function'];
                $valid = $length === null ? $value === null
                    : is_string($value) && strlen($value) === $length && $check($value);
                if($usage->getLength() !== $limit || !$valid) {
                    $failures[$descriptor] = $value;
                }
            }
            return $failures;
        },
        'assert' => static fn($failures) => $failures === []
    ],
    '1004' => [
        'description' => 'SCOR adapters read printed references and emit compact JSON or formatted TXT.',
        'act' => static function() {
            $json = new DataAdapterJsonText();
            $txt = new DataAdapterTxtText();
            $failures = [];
            foreach([
                ['scor/iso', 'RF47ABC123', 'RF47 ABC1 23'],
                ['scor/bba', '001234567803', '+++001/2345/67803+++'],
                ['scor/cur', '271234567', '2 7123 4567']
            ] as [$descriptor, $compact, $printed]) {
                if($json->adaptIn($printed, $descriptor) !== $compact || $json->adaptOut($compact, $descriptor) !== $compact
                    || $txt->adaptIn($printed, $descriptor) !== $compact || $txt->adaptOut($compact, $descriptor) !== $printed) {
                    $failures[] = $descriptor;
                }
            }
            return $failures;
        },
        'assert' => static fn($failures) => $failures === []
    ]
];

foreach([
    '1101' => ['scor/iso', 25,
        ['RF47ABC123', 'RF25A', 'RF40123456789012345678901'],
        ['RF48ABC123', 'AB47ABC123', 'RF47ABC-123', 'RF47', 'RF191234567890123456789012']],
    '1102' => ['scor/bba', 12,
        ['001234567803', '000000009797'],
        ['001234567804', '000000009700', '00123456780', '0012345678030', '001234567A03']],
    '1103' => ['scor/cur', 16,
        ['0123456', '271234567', '170000001', '42123456789012', '0123456789012345'],
        ['371234567', '181234567', '26000000', '730000000000000', '1123456789012345', '01234A6']],
    '1104' => ['scor/iso:5', 5, ['RF25A'], ['RF47ABC123']]
] as $id => [$descriptor, $length, $valid, $invalid]) {
    $tests[$id] = [
        'description' => "Usage {$descriptor} validates compact references against its format, length and check digits.",
        'act' => static function() use($descriptor, $length, $valid, $invalid) {
            $usage = UsageFactory::create($descriptor);
            $check = $usage->getConstraints()['invalid_scor']['function'];
            return [
                'expected_usage' => $usage instanceof UsageScor && $usage->getLength() === $length,
                'rejected' => array_values(array_filter($valid, static fn($value) => !$check($value))),
                'accepted' => array_values(array_filter([...$invalid, '', 1234567], $check)),
                'accepts_null' => $check(null)
            ];
        },
        'assert' => static fn($result) => $result['expected_usage'] && $result['accepts_null']
            && $result['rejected'] === [] && $result['accepted'] === []
    ];
}
