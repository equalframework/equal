<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\orm\UsageFactory;

$tests = [
    '1001' => [
        'description' => 'Binary usage defaults to the upload limit and applies custom limits to the number of bytes.',
        'act' => static function() {
            $default = UsageFactory::create('binary');
            $small = UsageFactory::create('binary:4');
            $check = $small->getConstraints()['size_exceeded']['function'];
            return [
                $default->getLength() === (int) constant('UPLOAD_MAX_FILE_SIZE'),
                $small->getLength() === 4,
                $check("a\0bc"),
                !$check("a\0bcd")
            ];
        },
        'assert' => static fn($result) => $result === [true, true, true, true]
    ],
    '1002' => [
        'description' => 'Date usage checks integer values and bounds its day, month, year and timestamp representations.',
        'act' => static function() {
            $failures = [];
            foreach([
                ['date/day', 31, 32],
                ['date/month', 12, 13],
                ['date/year', 9999, 10000],
                ['date/plain', PHP_INT_MAX, -1]
            ] as [$descriptor, $valid, $invalid]) {
                $constraints = UsageFactory::create($descriptor)->getConstraints();
                $check_type = $constraints['invalid_type']['function'];
                $check_date = $constraints[0]['invalid_date']['function'];
                if(!$check_type($valid) || $check_type((string) $valid) || !$check_date($valid) || $check_date($invalid)) {
                    $failures[] = $descriptor;
                }
            }
            return $failures;
        },
        'assert' => static fn($failures) => $failures === []
    ],
    '1003' => [
        'description' => 'Date usage generates values in the range of its requested component.',
        'act' => static function() {
            $failures = [];
            foreach([
                ['date/day', 1, 31],
                ['date/month', 1, 12],
                ['date/year', 1, 9999],
                ['date/yearweek', 1, 52],
                ['date/yearday', 1, 365]
            ] as [$descriptor, $min, $max]) {
                $value = UsageFactory::create($descriptor)->generateRandomValue();
                if(!is_int($value) || $value < $min || $value > $max) {
                    $failures[$descriptor] = $value;
                }
            }
            $timestamp = UsageFactory::create('date/time')->generateRandomValue();
            if($timestamp < strtotime('1970-01-01 00:00:00') || $timestamp > time()) {
                $failures['date/time'] = $timestamp;
            }
            return $failures;
        },
        'assert' => static fn($failures) => $failures === []
    ],
    '1004' => [
        'description' => 'Text usage resolves named lengths, explicit overrides and the icon default.',
        'act' => static fn() => array_map(
            static fn($descriptor) => UsageFactory::create($descriptor)->getLength(),
            ['text/plain', 'text/plain.short', 'text/plain.small', 'text/plain.medium', 'text/plain.long', 'text/plain.short:12', 'icon']
        ),
        'assert' => static fn($lengths) => $lengths === [65000, 255, 65000, 16000000, 4000000000, 12, 255]
    ],
    '1005' => [
        'description' => 'Text usage measures byte length and generates bounded text with trailing whitespace trimmed.',
        'act' => static function() {
            $check = UsageFactory::create('text/plain:4')->getConstraints()['size_exceeded']['function'];
            $generated = UsageFactory::create('text/plain:40{20,30}')->generateRandomValue();
            return [$check('éé'), !$check('ééa'), strlen($generated)];
        },
        'assert' => static fn($result) => $result[0] && $result[1] && $result[2] >= 19 && $result[2] <= 30
    ],
    '1006' => [
        'description' => 'Text usage applies the selected format to JSON, XML, Markdown and wiki text.',
        'act' => static function() {
            $check_json = UsageFactory::create('text/json')->getConstraints()['broken_usage']['function'];
            $check_xml = UsageFactory::create('text/xml')->getConstraints()['broken_usage']['function'];
            $check_markdown = UsageFactory::create('text/markdown')->getConstraints()['broken_usage']['function'];
            $check_wiki = UsageFactory::create('text/wiki')->getConstraints()['broken_usage']['function'];
            return [
                $check_json('{"title":"Example"}'),
                !$check_json('{"title":}'),
                $check_json(''),
                $check_xml('<root><item/></root>'),
                $check_markdown('**Example**'),
                $check_wiki('[[Example]]')
            ];
        },
        'assert' => static fn($result) => $result === [true, true, true, true, true, true]
    ],
    '1007' => [
        'description' => 'HTML usage allows supported markup and link attributes, including literal ampersands and HTML5 word breaks.',
        'act' => static function() {
            $constraints = UsageFactory::create('text/html')->getConstraints();
            $check_format = $constraints['broken_usage']['function'];
            $check_safe = $constraints['unsafe_html']['function'];
            $html = '<p class="note"><a href="https://example.com" rel="noopener noreferrer" target="_blank">Tom & Ada</a><wbr></p>';
            $previous = libxml_use_internal_errors();
            try {
                return [$check_format($html), $check_safe($html), $check_safe('')];
            }
            finally {
                libxml_use_internal_errors($previous);
            }
        },
        'assert' => static fn($result) => $result === [true, true, true]
    ],
    '1008' => [
        'description' => 'HTML usage rejects comments, disallowed elements and attributes, and unsupported link options.',
        'act' => static function() {
            $check = UsageFactory::create('text/html')->getConstraints()['unsafe_html']['function'];
            $previous = libxml_use_internal_errors();
            try {
                return array_values(array_filter([
                    '<p><!-- a comment -->Text</p>',
                    '<form>Text</form>',
                    '<p title="Note">Text</p>',
                    '<a href="ftp://example.com">Link</a>',
                    '<a rel="tag">Link</a>',
                    '<a target="named-frame">Link</a>'
                ], $check));
            }
            finally {
                libxml_use_internal_errors($previous);
            }
        },
        'assert' => static fn($accepted) => $accepted === []
    ]
];
