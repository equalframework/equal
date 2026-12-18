<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\data\adapt\{
    DataAdapterJson,
    DataAdapterProviderJson,
    DataAdapterProviderSql,
    DataAdapterProviderSqlMySql,
    DataAdapterProviderSqlPostgreSql,
    DataAdapterProviderSqlSqlite,
    DataAdapterProviderSqlSqlSrv,
    DataAdapterProviderTxt,
    DataAdapterSql,
    DataAdapterTxt
};
use equal\data\adapt\adapters\DataAdapterDefault;
use equal\data\adapt\adapters\sql\{mysql, sqlite, sqlsrv};
use equal\data\adapt\adapters\sql\postgresql\{
    DataAdapterSqlBinaryPostgreSql,
    DataAdapterSqlBooleanPostgreSql,
    DataAdapterSqlTextPostgreSql
};
use equal\orm\UsageFactory;
use equal\services\Container;

$tests = [];

// Concrete SQL adapters and their expected default column types.
$sql_adapter_cases = [
    'MySql' => [
        'Array'    => [mysql\DataAdapterSqlArrayMySql::class, 'TEXT'],
        'Binary'   => [mysql\DataAdapterSqlBinaryMySql::class, 'BLOB'],
        'Boolean'  => [mysql\DataAdapterSqlBooleanMySql::class, 'TINYINT(4)'],
        'Date'     => [mysql\DataAdapterSqlDateMySql::class, 'DATE'],
        'DateTime' => [mysql\DataAdapterSqlDateTimeMySql::class, 'DATETIME'],
        'Integer'  => [mysql\DataAdapterSqlIntegerMySql::class, 'INT(11)'],
        'Real'     => [mysql\DataAdapterSqlRealMySql::class, 'DECIMAL(10,2)'],
        'Text'     => [mysql\DataAdapterSqlTextMySql::class, 'VARCHAR(255)'],
        'Time'     => [mysql\DataAdapterSqlTimeMySql::class, 'TIME']
    ],
    'Sqlite' => [
        'Array'    => [sqlite\DataAdapterSqlArraySqlite::class, 'VARCHAR'],
        'Binary'   => [sqlite\DataAdapterSqlBinarySqlite::class, 'BLOB'],
        'Boolean'  => [sqlite\DataAdapterSqlBooleanSqlite::class, 'BOOLEAN'],
        'Date'     => [sqlite\DataAdapterSqlDateSqlite::class, 'DATE'],
        'DateTime' => [sqlite\DataAdapterSqlDateTimeSqlite::class, 'DATETIME'],
        'Integer'  => [sqlite\DataAdapterSqlIntegerSqlite::class, 'INTEGER'],
        'Real'     => [sqlite\DataAdapterSqlRealSqlite::class, 'FLOAT'],
        'Text'     => [sqlite\DataAdapterSqlTextSqlite::class, 'TEXT'],
        'Time'     => [sqlite\DataAdapterSqlTimeSqlite::class, 'TIME']
    ],
    'SqlSrv' => [
        'Array'    => [sqlsrv\DataAdapterSqlArraySqlSrv::class, 'VARCHAR'],
        'Binary'   => [sqlsrv\DataAdapterSqlBinarySqlSrv::class, 'varbinary(max)'],
        'Boolean'  => [sqlsrv\DataAdapterSqlBooleanSqlSrv::class, 'bit'],
        'Date'     => [sqlsrv\DataAdapterSqlDateSqlSrv::class, 'date'],
        'DateTime' => [sqlsrv\DataAdapterSqlDateTimeSqlSrv::class, 'datetime2'],
        'Integer'  => [sqlsrv\DataAdapterSqlIntegerSqlSrv::class, 'int'],
        'Real'     => [sqlsrv\DataAdapterSqlRealSqlSrv::class, 'float(24)'],
        'Text'     => [sqlsrv\DataAdapterSqlTextSqlSrv::class, 'nvarchar(255)'],
        'Time'     => [sqlsrv\DataAdapterSqlTimeSqlSrv::class, 'time']
    ]
];
$sql_php_types = [
    'Array' => 'array', 'Binary' => 'string', 'Boolean' => 'boolean',
    'Date' => 'integer', 'DateTime' => 'integer', 'Integer' => 'integer',
    'Real' => 'float', 'Text' => 'string', 'Time' => 'integer'
];

$test_id = 1001;
foreach($sql_adapter_cases as $dialect => $cases) {
    foreach($cases as $type => [$class, $column_type]) {
        $tests[$test_id++] = [
            'description' => "Report the {$dialect} {$type} adapter identity, PHP input type, and default column type.",
            'act'         => function() use($class) {
                $adapter = new $class();
                return [$adapter->getType(), $adapter->castInType(), $adapter->castOutType()];
            },
            'assert'      => fn($types) => $types === ['sql/'.strtolower($type), $sql_php_types[$type], $column_type]
        ];
    }
}

$tests[1101] = [
    'description' => 'Choose MySQL text storage at each column-size boundary.',
    'act'         => function() {
        $adapter = new mysql\DataAdapterSqlTextMySql();
        return array_map(
            fn($length) => $adapter->castOutType(UsageFactory::create("text/plain:{$length}")),
            [1, 255, 256, 65535, 65536, 16777215, 16777216]
        );
    },
    'assert'      => fn($types) => $types === ['VARCHAR(1)', 'VARCHAR(255)', 'TEXT', 'TEXT', 'MEDIUMTEXT', 'MEDIUMTEXT', 'LONGTEXT']
];
$tests[1102] = [
    'description' => 'Choose MySQL binary storage at each BLOB size boundary.',
    'act'         => function() {
        $adapter = new mysql\DataAdapterSqlBinaryMySql();
        return array_map(fn($length) => $adapter->castOutType("binary:{$length}"), [65535, 65536, 16777215, 16777216]);
    },
    'assert'      => fn($types) => $types === ['BLOB', 'MEDIUMBLOB', 'MEDIUMBLOB', 'LONGBLOB']
];
$tests[1103] = [
    'description' => 'Include the fractional scale in MySQL decimal precision.',
    'act'         => fn() => (new mysql\DataAdapterSqlRealMySql())->castOutType('number/real:5.3'),
    'assert'      => fn($type) => $type === 'DECIMAL(8,3)'
];
$tests[1104] = [
    'description' => 'Select bounded or unbounded text columns for SQL Server and PostgreSQL.',
    'act'         => function() {
        $sql_server = new sqlsrv\DataAdapterSqlTextSqlSrv();
        $postgres = new DataAdapterSqlTextPostgreSql();
        return [
            $sql_server->castOutType('text/plain:255'),
            $sql_server->castOutType(UsageFactory::create('text/plain:256')),
            $postgres->castOutType(),
            $postgres->castOutType('text/plain:10485760'),
            $postgres->castOutType(UsageFactory::create('text/plain:10485761'))
        ];
    },
    'assert'      => fn($types) => $types === ['nvarchar(255)', 'nvarchar(max)', 'VARCHAR(255)', 'VARCHAR(10485760)', 'TEXT']
];
$tests[1105] = [
    'description' => 'Read PostgreSQL boolean representations and preserve nulls on input and output.',
    'act'         => function() {
        $adapter = new DataAdapterSqlBooleanPostgreSql();
        return [
            $adapter->castOutType(),
            array_map(fn($value) => $adapter->adaptIn($value, 'number/boolean'), ['t', 'FALSE', true, null]),
            array_map(fn($value) => $adapter->adaptOut($value, 'number/boolean'), [true, false, null])
        ];
    },
    'assert'      => fn($result) => $result === ['BOOLEAN', [true, false, true, null], [true, false, null]]
];
$tests[1106] = [
    'description' => 'Decode PostgreSQL bytea hex values and retain nulls.',
    'act'         => function() {
        $adapter = new DataAdapterSqlBinaryPostgreSql();
        return [$adapter->castOutType(), $adapter->adaptIn('\\x0041', 'binary'), $adapter->adaptIn(null, 'binary')];
    },
    'assert'      => fn($result) => $result === ['BYTEA', "\0A", null]
];

// Each input and output fixture is a pair of the supplied value and its expected conversion.
$timestamp = strtotime('2026-03-15T13:24:30Z');
$midnight = strtotime('2026-03-15T00:00:00Z');
$conversion_cases = [
    'JSON' => [
        'number/boolean' => ['boolean', 'boolean', 'Boolean', [['TRUE', true], ['0', false], ['unknown', null]], [[1, true], [null, null]]],
        'number/integer' => ['integer', 'integer', 'Number', [['3KiB', 3072], [null, null]], [['42', 42], [null, null]]],
        'number/real:5.2' => ['real', 'float', 'Number', [['12.346', 12.35], ['invalid', null]], [['12.346', 12.35], [null, null]]],
        'date/plain' => ['date', 'integer', 'Date', [[$timestamp, $midnight], ['2026-03-15T13:24:30Z', $midnight], ['invalid', null]], [[$timestamp, '2026-03-15T00:00:00+00:00'], [null, null]]],
        'date/datetime' => ['datetime', 'integer', 'Date', [[$timestamp, $timestamp], ['2026-03-15T13:24:30Z', $timestamp], ['invalid', null], [null, null]], [[$timestamp, '2026-03-15T13:24:30+00:00'], [null, null]]],
        'date/month' => ['date.month', 'integer', 'Number', [['3', 3], ['2026-03-15', '3'], [null, null]], [[3, 3], [$timestamp, 3], [null, null]]],
        'date/year' => ['date.year', 'integer', 'Number', [['2026', 2026], ['2026-03-15', '2026'], [null, null]], [[2026, 2026], [$timestamp, 2026], [null, null]]],
        'time' => ['time', 'integer', 'String', [['01:02:03', 3723]], [[3723, '01:02:03'], [null, null]]],
        'text/plain' => ['text', 'string', 'String', [[42, '42'], [null, null]], [[42, '42'], [null, null]]]
    ],
    'SQL' => [
        'array' => ['array', 'array', 'VARCHAR', [['[1,2]', ['[1,2]']], [null, []]], [[[1, 2], '[1,2]'], [null, null]]],
        'binary' => ['binary', 'string', 'BLOB', [["\0A", "\0A"], [null, null]], [["\0A", 'h0x0041'], [null, null]]],
        'number/boolean' => ['boolean', 'boolean', 'BOOLEAN', [['1', true], ['0', false], [null, null]], [[true, '1'], [false, '0'], [null, null]]],
        'number/integer' => ['integer', 'integer', 'INTEGER', [['42', 42], [null, null]], [['42', 42], [null, null]]],
        'number/real:5.2' => ['real', 'float', 'FLOAT', [['12.346', 12.35], ['invalid', null]], [[12.346, '12.35'], [null, null]]],
        'date/plain' => ['date', 'integer', 'DATE', [['2026-03-15', $midnight], [null, null]], [[$timestamp, '2026-03-15'], [null, null]]],
        'date/datetime' => ['datetime', 'integer', 'DATETIME', [['2026-03-15 13:24:30', $timestamp], [null, null]], [[$timestamp, '2026-03-15 13:24:30'], [null, null]]],
        'time' => ['time', 'integer', 'TIME', [['01:02:03', 3723], [null, null]], [[3723, '01:02:03'], [null, null]]],
        'text/plain' => ['text', 'string', 'TEXT', [[42, '42'], [null, null]], [[42, '42'], [null, null]]]
    ],
    'TXT' => [
        'array' => ['array', 'array', '', [['one,two', ['one', 'two']], [null, []]], [['one,two', ['one', 'two']]]],
        'binary' => ['binary', 'string', '', [['AEE=', "\0A"], [null, '']], [["\0A", 'AEE=']]],
        'number/boolean' => ['boolean', 'boolean', '', [['1', true], ['0', false], [null, null]], [[true, 'vrai'], [false, 'faux']]],
        'number/integer' => ['integer', 'integer', '', [['42', 42], [null, null]], [[1034, '1.034']]],
        'date/plain' => ['date', 'integer', '', [['2026-03-15', null]], [[$timestamp, 'Sunday 15 March 2026']]],
        'date/datetime' => ['datetime', 'integer', '', [['2026-03-15 13:24:30', null]], [[$timestamp, '15/03/26 13:24']]],
        'date/month' => ['date.month', 'integer', '', [['3', 3], [null, null]], [[3, 3], [$timestamp, 3], [null, '']]],
        'date/year' => ['date.year', 'integer', '', [['2026', 2026], [null, null]], [[2026, 2026], [$timestamp, 2026], [null, '']]],
        'time' => ['time', 'integer', '', [['01:02:03', 3723], [null, null]], [[3723, strtotime('today midnight UTC') + 3723]]],
        'text/plain' => ['text', 'string', '', [[42, '42'], [null, null]], [[42, '42'], [null, null]]]
    ]
];
$providers = ['JSON' => new DataAdapterProviderJson(), 'SQL' => new DataAdapterProviderSqlSqlite(), 'TXT' => new DataAdapterProviderTxt()];
$test_id = 2001;
foreach($conversion_cases as $format => $cases) {
    foreach($cases as $usage => [$type, $input_type, $output_type, $inputs, $outputs]) {
        $tests[$test_id++] = [
            'description' => "Convert {$usage} values and report type metadata for the {$format} adapter.",
            'act'         => function() use($providers, $format, $usage, $inputs, $outputs) {
                $previous_timezone = date_default_timezone_get();
                date_default_timezone_set('UTC');
                try {
                    $adapter = $providers[$format]->get($usage);
                    return [
                        [$adapter->getType(), $adapter->castInType(), $adapter->castOutType()],
                        array_map(fn($case) => $adapter->adaptIn($case[0], $usage, 'fr'), $inputs),
                        array_map(fn($case) => $adapter->adaptOut($case[0], $usage, 'fr'), $outputs)
                    ];
                }
                finally {
                    date_default_timezone_set($previous_timezone);
                }
            },
            'assert'      => fn($result) => $result === [
                [($format === 'TXT' && $type === 'time' ? 'sql' : strtolower($format)).'/'.$type, $input_type, $output_type],
                array_column($inputs, 1),
                array_column($outputs, 1)
            ]
        ];
    }
}

$provider_cases = [
    DataAdapterProviderJson::class, DataAdapterProviderSql::class, DataAdapterProviderSqlMySql::class,
    DataAdapterProviderSqlPostgreSql::class, DataAdapterProviderSqlSqlite::class, DataAdapterProviderSqlSqlSrv::class,
    DataAdapterProviderTxt::class
];
$test_id = 2101;
foreach($provider_cases as $provider_class) {
    $tests[$test_id++] = [
        'description' => "Preserve values through the fallback adapter provided by {$provider_class}.",
        'act'         => function() use($provider_class) {
            $adapter = (new $provider_class())->get('locale');
            return [get_class($adapter), $adapter->getType(), $adapter->castInType(), $adapter->castOutType(),
                $adapter->adaptIn('fr_BE', 'locale'), $adapter->adaptOut('fr_BE', 'locale')];
        },
        'assert'      => fn($result) => $result === [DataAdapterDefault::class, 'default', '', '', 'fr_BE', 'fr_BE']
    ];
}

$adapter_cases = [
    'application/json' => [DataAdapterJson::class, 'json', 42],
    'application/sql' => [DataAdapterSql::class, 'sql', 42],
    'text/plain' => [DataAdapterTxt::class, 'txt', '42']
];
$test_id = 2201;
foreach($adapter_cases as $content_type => [$class, $format, $converted]) {
    $tests[$test_id++] = [
        'description' => "Resolve the {$format} facade and delegate conversions for usage strings and objects.",
        'act'         => function() use($content_type) {
            ['adapt' => $provider] = eQual::inject(['adapt']);
            $adapter = $provider->get($content_type);
            $output_first = $provider->get($content_type);
            $usage = UsageFactory::create('number/integer');
            return [
                get_class($adapter), $adapter->getType(), $adapter->castInType(), $adapter->castOutType(),
                $adapter->adaptIn(null, $usage), $adapter->adaptIn('42', $usage), $adapter->adaptIn('42', 'number/integer'),
                $adapter->adaptOut(42, $usage), $output_first->adaptOut(42, 'number/integer')
            ];
        },
        'assert'      => fn($result) => $result === [$class, $format, '', '', null, 42, 42, $converted, $converted]
    ];
}

$tests[2204] = [
    'description' => 'Reject an invalid media type before selecting an adapter.',
    'act'         => function() {
        try {
            eQual::inject(['adapt'])['adapt']->get('');
        }
        catch(Exception $exception) {
            return [$exception->getMessage(), $exception->getCode()];
        }
        return null;
    },
    'assert'      => fn($error) => $error === ['invalid_content_type', EQ_ERROR_INVALID_PARAM]
];
$tests[2301] = [
    'description' => 'Read native JSON arrays and legacy lists or maps, including incomplete containers.',
    'act'         => function() {
        $adapter = (new DataAdapterProviderJson())->get('array');
        $values = ['[1,2]', '[{name:alice,item:{a:null,b:blue},tail:ok}]', '[first, null, last]',
            '[broken', '{broken', '[[a, b], [c, d]]', '["a", b]', '[a, ]', '[{a}, b]'];
        return [
            [$adapter->getType(), $adapter->castInType(), $adapter->castOutType()],
            array_map(fn($value) => $adapter->adaptIn($value, 'array'), $values),
            $adapter->adaptOut([1, 2], 'array'), $adapter->adaptOut(null, 'array')
        ];
    },
    'assert'      => fn($result) => $result === [
        ['json/array', 'array', 'Array'],
        [[1, 2], [['name' => 'alice', 'item' => ['a' => null, 'b' => 'blue'], 'tail' => 'ok']], ['first', null, 'last'],
            ['[broken'], ['{broken'], [['a', 'b'], ['c', 'd']], ['a', 'b'], ['a'], [['a'], 'b']],
        [1, 2], null
    ]
];
$tests[2302] = [
    'description' => 'Read binary data URLs and uploaded files, and encode values as base64 for JSON.',
    'act'         => function() {
        \config\export('UPLOAD_MAX_FILE_SIZE');
        $adapter = (new DataAdapterProviderJson())->get('binary');
        $file = tempnam(sys_get_temp_dir(), 'equal-adapter-');
        if($file === false) {
            throw new RuntimeException('Unable to create the binary adapter fixture.');
        }
        try {
            file_put_contents($file, "\0A");
            return [
                [$adapter->getType(), $adapter->castInType(), $adapter->castOutType()],
                $adapter->adaptIn('data:application/octet-stream;base64,AEE=', 'binary'),
                $adapter->adaptIn('', 'binary'),
                $adapter->adaptIn(['tmp_name' => $file, 'size' => 2], 'binary'),
                $adapter->adaptOut("\0A", 'binary'),
                $adapter->adaptOut(null, 'binary')
            ];
        }
        finally {
            unlink($file);
        }
    },
    'assert'      => fn($result) => $result === [['json/binary', 'string', 'String'], "\0A", null, "\0A", 'AEE=', null]
];
$tests[2303] = [
    'description' => 'Reject a binary upload marked as oversized before trying to read its file.',
    'act'         => function() {
        try {
            (new DataAdapterProviderJson())->get('binary')->adaptIn(['tmp_name' => 'fixture', 'error' => UPLOAD_ERR_FORM_SIZE], 'binary');
        }
        catch(Exception $exception) {
            return [$exception->getMessage(), $exception->getCode()];
        }
        return null;
    },
    'assert'      => fn($error) => $error === ['file_exceeds_maximum_size', EQ_ERROR_INVALID_PARAM]
];
$tests[2305] = [
    'description' => 'Localize numeric ranges, percentages, rates, and money for text export.',
    'act'         => function() {
        $container = Container::getInstance();
        $original_orm = $container->get('orm');
        $original_cache = $GLOBALS['_equal_core_setting_cache'] ?? null;
        $container->set('orm', new class {
            public function search($entity, $domain) {
                return [];
            }
        });
        unset($GLOBALS['_equal_core_setting_cache']['core.locale.currency']);
        try {
            $adapter = (new DataAdapterProviderTxt())->get('number/real:5.2');
            return [
                [$adapter->getType(), $adapter->castInType(), $adapter->castOutType()],
                $adapter->adaptIn('1234.567', 'number/real:5.2'),
                $adapter->adaptIn('invalid', 'number/real:5.2'),
                $adapter->adaptOut(1234.56, 'number/real:5.2', 'fr'),
                $adapter->adaptOut(12.5, 'amount/percent:3.2', 'fr'),
                $adapter->adaptOut(12.5, 'amount/rate:3.2', 'fr'),
                $adapter->adaptOut(12.5, 'amount/money:3.2', 'fr'),
                $adapter->adaptOut(12.5, 'amount/money:3.2', 'en'),
                $adapter->adaptOut(12.5, UsageFactory::create('text/plain:10')),
                $adapter->adaptOut(null, 'number/real:5.2')
            ];
        }
        finally {
            $container->set('orm', $original_orm);
            if($original_cache === null) {
                unset($GLOBALS['_equal_core_setting_cache']);
            }
            else {
                $GLOBALS['_equal_core_setting_cache'] = $original_cache;
            }
        }
    },
    'assert'      => fn($result) => $result === [
        ['txt/real', 'float', ''], 1234.57, null, '1.234,56', '12,50%', '12,50', '12,50 $', '$12.50', '13', null
    ]
];
