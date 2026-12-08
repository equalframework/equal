<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\orm\UsageFactory;
use equal\orm\usages\Usage;

$tests = [
    '1001' => [
        'description' => 'An unrecognized usage type retains its descriptor metadata and supplies no constraints or generated value.',
        'act' => static fn() => UsageFactory::create('custom[3]/one.two:5.2{0,99}'),
        'assert' => static fn($usage) => get_class($usage) === Usage::class
            && $usage->getName() === 'custom[3]/one.two:5.2{0,99}'
            && $usage->getType() === 'custom'
            && $usage->getSize() === 3
            && $usage->getSubtype() === 'one.two'
            && $usage->getSubtype(1) === 'two'
            && $usage->getSubtype(2) === null
            && $usage->getPrecision() === 5 && $usage->getScale() === 2
            && $usage->getMin() === 0 && $usage->getMax() === 99
            && $usage->getConstraints() === [] && $usage->generateRandomValue() === null
    ],
    '1002' => [
        'description' => 'Number usage checks boolean values, integer digit counts, natural numbers and configured bounds.',
        'act' => static function() {
            $failures = [];
            foreach([
                ['number/boolean', 'not_boolean', 1, 2],
                ['number/integer:2', 'not_integer', '-42', '1.5'],
                ['number/integer:2', 'size_exceeded', '-42', '123'],
                ['number/integer:2{10,20}', 'too_low', 10, 9],
                ['number/integer:2{10,20}', 'too_high', 20, 21],
                ['number/natural:2', 'not_natural', '42', '-1'],
                ['number/natural:2{10,20}', 'too_low', 10, 9],
                ['number/natural:2{10,20}', 'too_high', 20, 21]
            ] as [$descriptor, $error, $valid, $invalid]) {
                $check = UsageFactory::create($descriptor)->getConstraints()[$error]['function'];
                if(!$check($valid) || $check($invalid)) {
                    $failures[] = "{$descriptor} {$error}";
                }
            }
            return $failures;
        },
        'assert' => static fn($failures) => $failures === []
    ],
    '1003' => [
        'description' => 'Real number usage enforces precision, scale, and numeric bounds.',
        'act' => static function() {
            $usage = UsageFactory::create('number/real:3.2{1,20}');
            $constraints = $usage->getConstraints();
            $check_format = $constraints['not_real']['function'];
            $check_min = $constraints['too_low']['function'];
            $check_max = $constraints['too_high']['function'];
            $scale_only = UsageFactory::create('number/real:4');
            return [
                $check_format('123.45') === 1,
                $check_format('1234.5') === 0,
                $check_format('12.345') === 0,
                $check_min(1) && !$check_min(0.99),
                $check_max(20) && !$check_max(20.01),
                $scale_only->getPrecision() === 10 && $scale_only->getScale() === 4
            ];
        },
        'assert' => static fn($result) => $result === [true, true, true, true, true, true]
    ],
    '1004' => [
        'description' => 'Number usage generates values in the requested ranges and produces hexadecimal strings of the requested length.',
        'act' => static function() {
            return [
                UsageFactory::create('number/boolean')->generateRandomValue(),
                UsageFactory::create('number/integer:3')->generateRandomValue(),
                UsageFactory::create('number/integer:2{10,20}')->generateRandomValue(),
                UsageFactory::create('number/real:3.2')->generateRandomValue(),
                UsageFactory::create('number/real:3.2{1,2}')->generateRandomValue(),
                UsageFactory::create('number/hexadecimal:5')->generateRandomValue()
            ];
        },
        'assert' => static function($values) {
            [$boolean, $integer, $bounded_integer, $real, $bounded_real, $hex] = $values;
            return is_bool($boolean)
                && is_int($integer) && abs($integer) <= 999
                && is_int($bounded_integer) && $bounded_integer >= 10 && $bounded_integer <= 20
                && is_float($real) && abs($real) < 1000 && $real === round($real, 2)
                && is_float($bounded_real) && $bounded_real >= 1 && $bounded_real <= 2 && $bounded_real === round($bounded_real, 2)
                && strlen($hex) === 5 && ctype_xdigit($hex);
        }
    ],
    '1005' => [
        'description' => 'Password usage applies descriptor length rules and validates the configured complexity policy.',
        'act' => static function() {
            $default = UsageFactory::create('password');
            $bounded = UsageFactory::create('password{12,80}');
            $check_default = $default->getConstraints()['invalid_password']['function'];
            $check_bounded = $bounded->getConstraints()['invalid_password']['function'];
            $check_complex = UsageFactory::create('password/nist')->getConstraints()['invalid_password']['function'];
            return [
                $default->getLength() === 255 && $default->getMin() === 8,
                $bounded->getMax() === 70 && !$check_bounded(str_repeat('a', 11)) && $check_bounded(str_repeat('a', 12)),
                !$check_default('short') && $check_default('longenough'),
                $check_complex('Example1!') && !$check_complex('Example12'),
                preg_match('/^[a-zA-Z0-9]{10}\z/', $default->generateRandomValue()) === 1
            ];
        },
        'assert' => static fn($result) => $result === [true, true, true, true, true]
    ],
    '1006' => [
        'description' => 'Currency usage distinguishes alphabetic and numeric descriptors.',
        'act' => static function() {
            $alpha = UsageFactory::create('currency');
            $numeric = UsageFactory::create('currency/iso-4217.numeric');
            $check_alpha = $alpha->getConstraints()['invalid_currency']['function'];
            $check_numeric = $numeric->getConstraints()['invalid_currency']['function'];
            $generated = $alpha->generateRandomValue();
            return [
                $alpha->getLength() === 3 && $numeric->getLength() === 3,
                $check_alpha('USD') && !$check_alpha('840'),
                $check_numeric('840') && !$check_numeric('USD') && !$check_numeric('999'),
                strlen($generated) === 3 && $check_alpha($generated)
            ];
        },
        'assert' => static fn($result) => $result === [true, true, true, true]
    ]
];
