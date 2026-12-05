<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

/** @var \equal\setting\SettingManager $setting */
['setting' => $setting] = eQual::inject(['setting']);

$tests = [

    '2001' => [
        'description' => 'Create a setting without existing section via SettingManager',
        'help' => 'Ensure a section is auto-created when it does not exist.',
        'arrange' => function () {
            return uniqid('section_');
        },
        'act' => function ($section) use ($setting) {
            $setting->ensureValue('testpkg', $section, 'param_2001', 'val');
            return $setting->getValue('testpkg', $section, 'param_2001');
        },
        'assert' => function ($result) {
            return $result === 'val';
        }
    ],

    '2002' => [
        'description' => 'Create setting with default value via SettingManager',
        'help' => 'Assert creation of setting and initial default value.',
        'arrange' => function () {
            return true;
        },
        'act' => function () use ($setting) {
            $setting->ensureValue('testpkg', 'demo', 'param_2002', 'default');
            return $setting->getValue('testpkg', 'demo', 'param_2002');
        },
        'assert' => function ($val) {
            return $val === 'default';
        }
    ],

    '2003' => [
        'description' => 'Get value for a non-existing setting via SettingManager',
        'help' => 'Should return default if setting not found.',
        'arrange' => function () {
            return true;
        },
        'act' => function () use ($setting) {
            return $setting->getValue('fakepkg', 'demo', 'param_2003', 'fallback');
        },
        'assert' => function ($val) {
            return $val === 'fallback';
        }
    ],

    '2004' => [
        'description' => 'Get value with default selector via SettingManager',
        'help' => 'Should retrieve the global default setting value.',
        'arrange' => function () use ($setting) {
            $setting->ensureValue('testpkg', 'demo', 'param_2004', 'yes');
        },
        'act' => function () use ($setting) {
            return $setting->getValue('testpkg', 'demo', 'param_2004', 'no');
        },
        'assert' => function ($val) {
            return $val === 'yes';
        }
    ],

    '2005' => [
        'description' => 'Get user-specific override via SettingManager',
        'help' => 'Return the value assigned to a specific user_id context.',
        'arrange' => function () use ($setting) {
            $setting->ensureValue('testpkg', 'demo', 'param_2005', 'user_val', ['user_id' => 999]);
        },
        'act' => function () use ($setting) {
            return $setting->getValue('testpkg', 'demo', 'param_2005', null, ['user_id' => 999]);
        },
        'assert' => function ($val) {
            return $val === 'user_val';
        }
    ],

    '2011' => [
        'description' => 'fetchAndAdd returns incremented value via SettingManager',
        'help' => 'Should increase sequence value atomically.',
        'arrange' => function () use ($setting) {
            $setting->ensureSequence('testpkg', 'seq', 'param_2011', 101, ['user_id' => 10]);
            $setting->setSequence('testpkg', 'seq', 'param_2011', 101, ['user_id' => 10]);
        },
        'act' => function () use ($setting) {
            return $setting->fetchAndAdd('testpkg', 'seq', 'param_2011', 1, ['user_id' => 10]);
        },
        'assert' => function ($current) use ($setting) {
            return $current === 101
                && 102 === $setting->getSequence('testpkg', 'seq', 'param_2011', null, ['user_id' => 10]);
        }
    ],

    '2014' => [
        'description' => 'formatNumber uses configured formatting via SettingManager',
        'help' => 'Should apply configured number formatting rules.',
        'arrange' => function () use ($setting) {
            $setting->ensureValue('core', 'locale', 'numbers.decimal_separator', '.');
            $setting->ensureValue('core', 'locale', 'numbers.thousands_separator', ',');
            $setting->ensureValue('core', 'locale', 'numbers.decimal_precision', 2);
        },
        'act' => function () use ($setting) {
            return $setting->formatNumber(1234.5612);
        },
        'assert' => function ($formatted) use ($setting) {
            $decimal_separator = $setting->getValue('core', 'locale', 'numbers.decimal_separator');
            $thousands_separator = $setting->getValue('core', 'locale', 'numbers.thousands_separator');
            $decimal_precision = $setting->getValue('core', 'locale', 'numbers.decimal_precision');

            $expected = '1' . $thousands_separator . '234' . $decimal_separator . substr('5612', 0, $decimal_precision);
            return $formatted === $expected;
        }
    ],

    '2015' => [
        'description' => 'formatNumberCurrency respects symbol position via SettingManager',
        'help' => 'Applies currency symbol correctly before/after value.',
        'arrange' => function () use ($setting) {
            $setting->ensureValue('core', 'locale', 'currency.symbol_position', 'after');
            $setting->ensureValue('core', 'locale', 'currency.decimal_precision', 2);
            $setting->ensureValue('core', 'locale', 'currency', '€');
        },
        'act' => function () use ($setting) {
            return $setting->formatNumberCurrency(42);
        },
        'assert' => function ($res) use ($setting) {
            $decimal_separator = $setting->getValue('core', 'locale', 'numbers.decimal_separator');
            $currency_symbol = $setting->getValue('core', 'locale', 'currency');
            $expected = '42' . $decimal_separator . '00' . ' ' . $currency_symbol;
            return $res === $expected;
        }
    ]

];
