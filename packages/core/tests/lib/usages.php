<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\orm\UsageFactory;
use equal\orm\usages\UsageCountry;
use equal\orm\usages\UsageLanguage;
use equal\orm\usages\UsageLocale;
use equal\orm\usages\UsageTime;
use equal\orm\usages\UsageUri;

$tests = [
    '1001' => [
        'description' => 'Country usage distinguishes alpha-2, alpha-3, and numeric codes.',
        'act' => function() {
            $results = [];
            foreach([
                ['country', 3, 'BEL', 'BE'],
                ['country/iso-3166:2', 2, 'BE', 'BEL'],
                ['country/country.numeric', 3, '056', 'BEL']
            ] as [$descriptor, $length, $valid, $invalid]) {
                $usage = UsageFactory::create($descriptor);
                $check = $usage->getConstraints()['invalid_country']['function'];
                $results[$descriptor] = $usage instanceof UsageCountry
                    && $usage->getLength() === $length
                    && $check($valid) && !$check($invalid);
                if($descriptor !== 'country/country.numeric') {
                    $generated = $usage->generateRandomValue();
                    $results[$descriptor] = $results[$descriptor] && strlen($generated) === $length && $check($generated);
                }
            }
            return $results;
        },
        'assert' => fn($results) => !in_array(false, $results, true)
    ],
    '1002' => [
        'description' => 'Language usage validates and generates codes of the requested length.',
        'act' => function() {
            $results = [];
            foreach([['language', 2, 'en', 'eng'], ['language/iso-639:3', 3, 'eng', 'en']] as [$descriptor, $length, $valid, $invalid]) {
                $usage = UsageFactory::create($descriptor);
                $check = $usage->getConstraints()['invalid_language']['function'];
                $generated = $usage->generateRandomValue();
                $results[$descriptor] = $usage instanceof UsageLanguage
                    && $usage->getLength() === $length
                    && $check($valid) && !$check($invalid)
                    && strlen($generated) === $length && $check($generated);
            }
            return $results;
        },
        'assert' => fn($results) => !in_array(false, $results, true)
    ],
    '1003' => [
        'description' => 'Locale usage accepts an optional region and checks language and country independently.',
        'act' => function() {
            $usage = UsageFactory::create('locale');
            $constraints = $usage->getConstraints();
            $check_language = $constraints['invalid_language']['function'];
            $check_country = $constraints['invalid_country']['function'];
            $generated = $usage->generateRandomValue();
            return [
                $usage instanceof UsageLocale && $usage->getLength() === 5,
                $check_language('fr') && $check_country('fr'),
                $check_language('fr_BE') && $check_country('fr_BE'),
                !$check_language('zz_BE') && $check_country('zz_BE'),
                $check_language('fr_ZZ') && !$check_country('fr_ZZ'),
                strlen($generated) === 5 && $check_language($generated) && $check_country($generated)
            ];
        },
        'assert' => fn($results) => $results === [true, true, true, true, true, true]
    ],
    '1004' => [
        'description' => 'Plain time usage generates a 24-hour time with seconds.',
        'act' => fn() => UsageFactory::create('time/plain'),
        'assert' => fn($usage) => $usage instanceof UsageTime
            && $usage->getConstraints() === []
            && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]\z/', $usage->generateRandomValue()) === 1
    ],
    '1005' => [
        'description' => 'IBAN usage checks the format separately from the account checksum.',
        'act' => function() {
            $usage = UsageFactory::create('uri/urn.iban');
            $constraints = $usage->getConstraints();
            $check_format = $constraints['invalid_iban_syntax']['function'];
            $check_checksum = $constraints['invalid_iban_modulo']['function'];
            return [
                $usage instanceof UsageUri && $usage->getLength() === 34,
                $check_format('BE68539007547034') && $check_checksum('BE68539007547034'),
                $check_format('BE00539007547034') && !$check_checksum('BE00539007547034'),
                !$check_format('BE68-5390-0754-7034')
            ];
        },
        'assert' => fn($results) => $results === [true, true, true, true]
    ],
    '1006' => [
        'description' => 'URI usage respects explicit length overrides and provides a fallback for unspecified subtypes.',
        'act' => function() {
            $usage = UsageFactory::create('uri');
            return [
                $usage->getLength(),
                $usage->getConstraints(),
                parse_url($usage->generateRandomValue(), PHP_URL_HOST),
                UsageFactory::create('uri/url:80')->getLength()
            ];
        },
        'assert' => fn($results) => $results[0] === 1024 && $results[1] === []
            && is_string($results[2]) && $results[2] !== '' && $results[3] === 80
    ]
];

foreach([
    '1101' => ['url', 1024, 'invalid_url', 'https://example.com/a?lang=en', 'https://bad host', '~^[a-z]+://~'],
    '1102' => ['url.relative', 1024, 'invalid_url', '/a/b?lang=en', 'https://example.com/a', '~^/[^/]~'],
    '1103' => ['url.tel', 20, 'invalid_url', 'tel:+32470123456', 'tel:abc', '/^tel:\+[1-9][0-9]{7,14}\z/'],
    '1104' => ['url.mailto', 320, 'invalid_url', 'mailto:test@example.com', 'mailto:not-an-address', '/^mailto:[^@]+@[^@]+\z/'],
    '1105' => ['urn.ean', 13, 'invalid_ean', '4006381333931', '400638133393', '/^[0-9]{13}\z/']
] as $id => [$subtype, $length, $error, $valid, $invalid, $pattern]) {
    $tests[$id] = [
        'description' => "URI {$subtype} usage exposes its default length, validates inputs, and generates the expected format.",
        'act' => fn() => UsageFactory::create("uri/{$subtype}"),
        'assert' => function($usage) use($length, $error, $valid, $invalid, $pattern) {
            $check = $usage->getConstraints()[$error]['function'];
            return $usage instanceof UsageUri
                && $usage->getLength() === $length
                && $check($valid) && !$check($invalid)
                && preg_match($pattern, $usage->generateRandomValue()) === 1;
        }
    ];
}
