<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\locale\Locale;

$withLocalePackage = function(array $locales, callable $run) {
    $package = 'locale_test_'.bin2hex(random_bytes(8));
    $root = QN_BASEDIR.'/packages/'.$package;
    if(!mkdir($root, 0700)) {
        throw new RuntimeException('Unable to create the locale test package.');
    }

    $cache_was_defined = array_key_exists('_equal_core_lang_cache', $GLOBALS);
    try {
        foreach($locales as $name => $schema) {
            $directory = $root.'/i18n/'.$name;
            if(!mkdir($directory, 0700, true)) {
                throw new RuntimeException('Unable to create the locale test directory.');
            }
            $contents = is_string($schema) ? $schema : json_encode($schema, JSON_THROW_ON_ERROR);
            if(file_put_contents($directory.'/locale.json', $contents) === false) {
                throw new RuntimeException('Unable to write the locale test fixture.');
            }
        }
        return $run($package, $root);
    }
    finally {
        unset($GLOBALS['_equal_core_lang_cache'][$package]);
        if(!$cache_was_defined && empty($GLOBALS['_equal_core_lang_cache'])) {
            unset($GLOBALS['_equal_core_lang_cache']);
        }
        foreach(array_keys($locales) as $name) {
            $directory = $root.'/i18n/'.$name;
            if(is_file($directory.'/locale.json')) {
                unlink($directory.'/locale.json');
            }
            if(is_dir($directory)) {
                rmdir($directory);
            }
        }
        if(is_dir($root.'/i18n')) {
            rmdir($root.'/i18n');
        }
        rmdir($root);
    }
};

$tests = [
    '1001' => [
        'description' => 'Read terms and formats from their respective sections in the default English locale.',
        'act'         => fn() => $withLocalePackage([
            'en' => ['terms' => ['date.short' => 'Short date'], 'formats' => ['date.short' => 'MM/DD/YYYY']],
            'fr' => ['terms' => ['date.short' => 'Date courte'], 'formats' => ['date.short' => 'DD/MM/YYYY']]
        ], fn($package) => [
            Locale::get_term($package, 'date.short'),
            Locale::get_format($package, 'date.short'),
            Locale::get_term($package, 'date.short', null, 'fr'),
            Locale::get_format($package, 'date.short', null, 'fr')
        ]),
        'assert'      => fn($values) => $values === ['Short date', 'MM/DD/YYYY', 'Date courte', 'DD/MM/YYYY']
    ],
    '1002' => [
        'description' => 'Preserve the types of values stored in a custom locale section.',
        'act'         => fn() => $withLocalePackage([
            'en' => ['custom' => ['zero' => 0, 'disabled' => false, 'blank' => '', 'choices' => ['one', 'two']]]
        ], fn($package) => [
            Locale::get($package, 'custom', 'zero', 99),
            Locale::get($package, 'custom', 'disabled', true),
            Locale::get($package, 'custom', 'blank', 'fallback'),
            Locale::get($package, 'custom', 'choices', [])
        ]),
        'assert'      => fn($values) => $values === [0, false, '', ['one', 'two']]
    ],
    '2001' => [
        'description' => 'Look up the full locale, then the regional locale, then the base language.',
        'act'         => fn() => $withLocalePackage([
            'fr_BE.UTF-8' => ['terms' => ['label' => 'exact']],
            'fr_BE' => ['terms' => ['label' => 'regional']],
            'fr' => ['terms' => ['label' => 'language']]
        ], fn($package) => [
            Locale::get_term($package, 'label', 'default', 'fr_BE.UTF-8'),
            Locale::get_term($package, 'label', 'default', 'fr_BE.ISO-8859-1'),
            Locale::get_term($package, 'label', 'default', 'fr_CA.UTF-8')
        ]),
        'assert'      => fn($values) => $values === ['exact', 'regional', 'language']
    ],
    '2002' => [
        'description' => 'Use the caller default for an item missing from the selected regional file.',
        'act'         => fn() => $withLocalePackage([
            'fr_BE' => ['terms' => ['regional' => 'Belgique']],
            'fr' => ['terms' => ['base' => 'Français']]
        ], fn($package) => [
            Locale::get_term($package, 'regional', 'default', 'fr_BE'),
            Locale::get_term($package, 'base', 'default', 'fr_BE')
        ]),
        'assert'      => fn($values) => $values === ['Belgique', 'default']
    ],
    '2003' => [
        'description' => 'Return defaults when no file matches the requested language.',
        'act'         => fn() => $withLocalePackage([
            'en' => ['terms' => ['label' => 'English']]
        ], fn($package) => [
            Locale::get_term($package, 'label', 'default', 'de_DE.UTF-8'),
            Locale::get_format($package, 'date.short', null, 'de_DE.UTF-8')
        ]),
        'assert'      => fn($values) => $values === ['default', null]
    ],
    '2004' => [
        'description' => 'Return the supplied defaults for missing sections, missing items, and null values.',
        'act'         => fn() => $withLocalePackage([
            'en' => ['terms' => ['null' => null]]
        ], fn($package) => [
            Locale::get_format($package, 'date.short', 'YYYY-MM-DD'),
            Locale::get_term($package, 'missing'),
            Locale::get_term($package, 'null', 'default')
        ]),
        'assert'      => fn($values) => $values === ['YYYY-MM-DD', null, 'default']
    ],
    '2005' => [
        'description' => 'Return the caller default when a locale file contains malformed JSON.',
        'act'         => fn() => $withLocalePackage([
            'en' => '{"terms":'
        ], fn($package) => Locale::get_term($package, 'label', 'default')),
        'assert'      => fn($value) => $value === 'default'
    ],
    '3001' => [
        'description' => 'Reuse a cached locale for the same package and requested language.',
        'act'         => fn() => $withLocalePackage([
            'en' => ['terms' => ['label' => 'original']]
        ], function($package, $root) {
            $original = Locale::get_term($package, 'label');
            $updated = '{"terms":{"label":"updated"}}';
            if(file_put_contents($root.'/i18n/en/locale.json', $updated) === false) {
                throw new RuntimeException('Unable to update the locale test fixture.');
            }
            return [
                $original,
                Locale::get_term($package, 'label'),
                Locale::get_term($package, 'label', null, 'en_US')
            ];
        }),
        'assert'      => fn($values) => $values === ['original', 'original', 'updated']
    ],
    '3002' => [
        'description' => 'Keep cached values for different packages separate.',
        'act'         => fn() => $withLocalePackage([
            'en' => ['terms' => ['label' => 'first']]
        ], fn($first) => $withLocalePackage([
            'en' => ['terms' => ['label' => 'second']]
        ], fn($second) => [
            Locale::get_term($first, 'label'),
            Locale::get_term($second, 'label'),
            Locale::get_term($first, 'label')
        ])),
        'assert'      => fn($values) => $values === ['first', 'second', 'first']
    ]
];
