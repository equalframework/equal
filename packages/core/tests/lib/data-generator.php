<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\data\DataGenerator;

$tests = [
    '1001' => [
        'description' => 'Generate identity fields and localized names, with a fallback for unsupported languages.',
        'act' => static function() {
            $fields = [];
            foreach(['username', 'firstname', 'lastname', 'fullname', 'legal_name'] as $name) {
                $fields[$name] = DataGenerator::generateFromField($name, ['type' => 'string'], 'fr');
            }
            return [$fields, DataGenerator::firstname('unknown'), DataGenerator::lastname(), DataGenerator::legalName('unknown')];
        },
        'assert' => static function($results) {
            [$fields, $first, $last, $business] = $results;
            return preg_match('/^[a-zA-Z-]+[0-9]{1,4}\z/', $fields['username']) === 1
                && preg_match('/^\p{L}/u', $fields['firstname']) === 1 && preg_match('/^\p{L}/u', $fields['lastname']) === 1
                && preg_match('/^\S+ .+/u', $fields['fullname']) === 1
                && str_contains($fields['legal_name'], ' ')
                && preg_match('/^\p{L}/u', $first) === 1 && preg_match('/^\p{L}/u', $last) === 1
                && str_contains($business, ' ');
        }
    ],
    '1002' => [
        'description' => 'Generate individual postal fields in addition to the complete address.',
        'act' => static function() {
            $fields = [];
            foreach(['street', 'dispatch', 'zip', 'city', 'state', 'country'] as $name) {
                $fields[$name] = DataGenerator::generateFromField('address_'.$name, ['type' => 'string'], 'fr');
            }
            return [$fields, DataGenerator::addressDispatch('en'), DataGenerator::address('unknown')];
        },
        'assert' => static function($results) {
            [$fields, $dispatch_en, $address] = $results;
            return preg_match('/\S+ \d{1,4}\z/u', $fields['street']) === 1
                && ($fields['dispatch'] === null || preg_match('/^Bte (?:[1-9]|[1-4][0-9]|50)\z/', $fields['dispatch']) === 1)
                && preg_match('/^[1-9][0-9]{3}\z/', $fields['zip']) === 1
                && $fields['city'] !== '' && $fields['state'] !== '' && $fields['country'] !== ''
                && ($dispatch_en === null || preg_match('/^Apartment (?:[1-9]|[1-4][0-9]|50)\z/', $dispatch_en) === 1)
                && preg_match('/,\s[1-9][0-9]{3} /', $address) === 1;
        }
    ],
    '1003' => [
        'description' => 'Fall back to the field default for a malformed usage and propagate invalid numeric ranges.',
        'act' => static function() {
            $fallback = DataGenerator::generateFromField('summary', ['type' => 'string', 'usage' => '?', 'default' => 'Fallback']);
            try {
                DataGenerator::generateFromField('ratio', ['type' => 'float', 'usage' => 'number/real:3.2{5,1}']);
                return [$fallback, null];
            }
            catch(InvalidArgumentException $e) {
                return [$fallback, [$e->getMessage(), $e->getCode()]];
            }
        },
        'assert' => static fn($result) => $result === ['Fallback', ['invalid_numeric_range', EQ_ERROR_INVALID_PARAM]]
    ],
    '1004' => [
        'description' => 'Reject non-finite, reversed, and overflowing numeric bounds.',
        'act' => static function() {
            $results = [];
            foreach([[0, INF], [2, 1], [(float) PHP_INT_MAX, (float) PHP_INT_MAX]] as [$min, $max]) {
                try {
                    DataGenerator::realNumber($min, $max, 2);
                    $results[] = null;
                }
                catch(InvalidArgumentException $e) {
                    $results[] = [$e->getMessage(), $e->getCode()];
                }
            }
            return $results;
        },
        'assert' => static fn($results) => $results === array_fill(0, 3, ['invalid_numeric_range', EQ_ERROR_INVALID_PARAM])
    ]
];
