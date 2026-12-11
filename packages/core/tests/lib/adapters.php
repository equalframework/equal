<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

/**
 * A global var `$test` is expected to be set by each tests set (that var is used in the `core_package_test` controller).
 * As the current file is injected in the global scope, this line is not mandatory and is left in order to ease the understanding.
 *
 * @var array   $test   Global var holding the test descriptors.
 */

use equal\data\adapt\{
    DataAdapterJson,
    DataAdapterSql,
    DataAdapterTxt,
    DataAdapterProviderJson,
    DataAdapterProviderSql,
    DataAdapterProviderSqlMySql,
    DataAdapterProviderSqlPostgreSql,
    DataAdapterProviderSqlSqlite,
    DataAdapterProviderSqlSqlSrv,
    DataAdapterProviderTxt
};
use equal\data\adapt\adapters\json\{
    DataAdapterJsonBoolean,
    DataAdapterJsonInteger,
    DataAdapterJsonReal,
    DataAdapterJsonText
};
use equal\data\adapt\adapters\sql\DataAdapterSqlText;
use equal\data\adapt\adapters\sql\mysql\DataAdapterSqlTextMySql;
use equal\data\adapt\adapters\sql\postgresql\DataAdapterSqlTextPostgreSql;
use equal\data\adapt\adapters\sql\sqlsrv\DataAdapterSqlTextSqlSrv;
use equal\data\adapt\adapters\txt\DataAdapterTxtText;
use equal\data\DataFormatter;
use equal\orm\UsageFactory;
use equal\orm\usages\UsageSecret;

global $test;

$tests = [

    // Usage Factory tests
    '1101' => [
            'description'   =>  "Usage Factory: identities assertions - numeric/real",
            'act'           =>  function () {
                    /** @var \equal\orm\usages\Usage    */
                    $usage = UsageFactory::create('numeric/real');
                    return $usage;
                },
            'assert'        =>  function($usage) {
                    return ($usage->getName() == 'numeric/real');
                }
        ],
    '1102' => [
            'description'   =>  "Usage Factory: identities assertions - numeric/integer",
            'act'           =>  function () {
                    /** @var \equal\orm\usages\Usage    */
                    $usage = UsageFactory::create('numeric/integer');
                    return $usage;
                },
            'assert'        =>  function($usage) {
                    return ($usage->getName() == 'numeric/integer');
                }
        ],
    '1103' => [
            'description'   =>  "Usage Factory: identities assertions - numeric/boolean",
            'act'           =>  function () {
                    /** @var \equal\orm\usages\Usage    */
                    $usage = UsageFactory::create('numeric/boolean');
                    return $usage;
                },
            'assert'        =>  function($usage) {
                    return ($usage->getName() == 'numeric/boolean');
                }
        ],
    '1104' => [
            'description'   =>  "Usage Factory: identities assertions - numeric/natural",
            'act'           =>  function () {
                    /** @var \equal\orm\usages\Usage    */
                    $usage = UsageFactory::create('numeric/natural');
                    return $usage;
                },
            'assert'        =>  function($usage) {
                    return ($usage->getName() == 'numeric/natural');
                }
        ],
    '1105' => [
            'description'   =>  "Usage Factory: absent numeric bounds remain undefined",
            'act'           =>  function () {
                    return UsageFactory::create('number/integer');
                },
            'assert'        =>  function($usage) {
                    return is_null($usage->getMin()) && is_null($usage->getMax());
                }
        ],
    '1106' => [
            'description'   =>  "Usage Factory: an explicit zero minimum is preserved",
            'act'           =>  function () {
                    return UsageFactory::create('number/integer{0}');
                },
            'assert'        =>  function($usage) {
                    $constraints = $usage->getConstraints();
                    return $usage->getMin() === 0
                        && is_null($usage->getMax())
                        && !$constraints['too_low']['function'](-1)
                        && $constraints['too_low']['function'](0)
                        && $constraints['too_high']['function'](1);
                }
        ],
    '1107' => [
            'description'   =>  "Usage Factory: an explicit zero range only accepts zero",
            'act'           =>  function () {
                    return UsageFactory::create('number/integer{0,0}');
                },
            'assert'        =>  function($usage) {
                    $constraints = $usage->getConstraints();
                    return $usage->getMin() === 0
                        && $usage->getMax() === 0
                        && !$constraints['too_low']['function'](-1)
                        && $constraints['too_low']['function'](0)
                        && $constraints['too_high']['function'](0)
                        && !$constraints['too_high']['function'](1);
                }
        ],
    '1108' => [
            'description'   =>  "Usage Factory: a minimum-only range has no implicit zero maximum",
            'act'           =>  function () {
                    return UsageFactory::create('number/integer:2{5}');
                },
            'assert'        =>  function($usage) {
                    $constraints = $usage->getConstraints();
                    $random_value = $usage->generateRandomValue();
                    return $usage->getMin() === 5
                        && is_null($usage->getMax())
                        && !$constraints['too_low']['function'](4)
                        && $constraints['too_low']['function'](5)
                        && $constraints['too_high']['function'](99)
                        && $random_value >= 5
                        && $random_value <= 99;
                }
        ],
    '1109' => [
            'description'   =>  "Usage Factory: a complete numeric range preserves both bounds",
            'act'           =>  function () {
                    return UsageFactory::create('number/integer{0,100}');
                },
            'assert'        =>  function($usage) {
                    return $usage->getMin() === 0 && $usage->getMax() === 100;
                }
        ],
    '1110' => [
            'description'   =>  "Usage Password: the default minimum differs from an explicit zero minimum",
            'act'           =>  function () {
                    return [
                        UsageFactory::create('password'),
                        UsageFactory::create('password{0}')
                    ];
                },
            'assert'        =>  function($usages) {
                    return $usages[0]->getMin() === 8
                        && $usages[1]->getMin() === 0
                        && is_null($usages[0]->getMax())
                        && is_null($usages[1]->getMax());
                }
        ],
    '1111' => [
            'description'   =>  "Usage Text: an explicit zero range generates an empty value",
            'act'           =>  function () {
                    return UsageFactory::create('text/plain:10{0,0}');
                },
            'assert'        =>  function($usage) {
                    return $usage->getMin() === 0
                        && $usage->getMax() === 0
                        && $usage->generateRandomValue() === '';
                }
        ],
    '1112' => [
            'description'   =>  "Usage Amount: an explicit zero range generates zero",
            'act'           =>  function () {
                    return UsageFactory::create('amount/money:2{0,0}');
                },
            'assert'        =>  function($usage) {
                    return $usage->getMin() === 0
                        && $usage->getMax() === 0
                        && $usage->generateRandomValue() === 0.0;
                }
        ],

    '1201' => [
            'description'   =>  "Usage Factory: identities assertions - amount/money",
            'act'           =>  function () {
                    /** @var \equal\orm\usages\Usage    */
                    $usage = UsageFactory::create('amount/money');
                    return $usage;
                },
            'assert'        =>  function($usage) {
                    return ($usage->getName() == 'amount/money');
                }
        ],


    // providers tests
    '2101' => [
            'description'   =>  "DataAdapterProvider: provider retrieval - JSON",
            'act'           =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'assert'        =>  function($adapter) {
                    return ($adapter instanceof DataAdapterJson);
                }
        ],

    '2201' => [
            'description'   =>  "DataAdapterProvider: provider retrieval - SQL",
            'act'           =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('sql');
                    return $adapter;
                },
            'assert'        =>  function($adapter) {
                    return ($adapter instanceof DataAdapterSql);
                }
        ],
    '2301' => [
            'description'   =>  "DataAdapterProvider: provider retrieval - TXT",
            'act'           =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('txt');
                    return $adapter;
                },
            'assert'        =>  function($adapter) {
                    return ($adapter instanceof DataAdapterTxt);
                }
        ],

    // DataAdapters retrieval
    '3101' => [
            'description'   =>  "DataAdapterProvider: DataAdatper retrieval - json/integer",
            'act'           =>  function () {
                    $dap = new DataAdapterProviderJson();
                    $adapter = $dap->get('number/integer:10{0,100}');
                    return $adapter;
                },
            'assert'        =>  function($adapter) {
                    return ($adapter instanceof DataAdapterJsonInteger);
                }
        ],
    '3102' => [
            'description'   =>  "DataAdapterProvider: DataAdatper retrieval - json/boolean",
            'act'           =>  function () {
                    $dap = new DataAdapterProviderJson();
                    $adapter = $dap->get('number/boolean');
                    return $adapter;
                },
            'assert'        =>  function($adapter) {
                    return ($adapter instanceof DataAdapterJsonBoolean);
                }
        ],
    '3103' => [
            'description'   =>  "DataAdapterProvider: DataAdatper retrieval - json/real",
            'act'           =>  function () {
                    $dap = new DataAdapterProviderJson();
                    $adapter = $dap->get('number/real:10.5');
                    return $adapter;
                },
            'assert'        =>  function($adapter) {
                    return ($adapter instanceof DataAdapterJsonReal);
                }
        ],
    '3104' => [
            'description'   =>  "DataAdapterProvider: DataAdatper retrieval - sql/password",
            'act'           =>  function () {
                    $dap = new DataAdapterProviderSql();
                    $adapter = $dap->get('password');
                    return $adapter;
                },
            'assert'        =>  function($adapter) {
                    return ($adapter instanceof DataAdapterSqlText);
                }
        ],
    '3105' => [
            'description'   =>  "DataAdapterProvider: text adapters retrieval - phone",
            'act'           =>  function () {
                    $providers = [
                        [new DataAdapterProviderJson(), DataAdapterJsonText::class],
                        [new DataAdapterProviderTxt(), DataAdapterTxtText::class],
                        [new DataAdapterProviderSqlMySql(), DataAdapterSqlTextMySql::class],
                        [new DataAdapterProviderSqlPostgreSql(), DataAdapterSqlTextPostgreSql::class],
                        [new DataAdapterProviderSqlSqlite(), DataAdapterSqlText::class],
                        [new DataAdapterProviderSqlSqlSrv(), DataAdapterSqlTextSqlSrv::class]
                    ];
                    foreach($providers as [$provider, $expectedClass]) {
                        if(!($provider->get('phone') instanceof $expectedClass)) {
                            return false;
                        }
                    }
                    return true;
                },
            'assert'        =>  function($result) {
                    return ($result === true);
                }
        ],
    '3106' => [
            'description'   =>  "DataAdapterProvider: text adapters retrieval - email",
            'act'           =>  function () {
                    $providers = [
                        [new DataAdapterProviderJson(), DataAdapterJsonText::class],
                        [new DataAdapterProviderTxt(), DataAdapterTxtText::class],
                        [new DataAdapterProviderSqlMySql(), DataAdapterSqlTextMySql::class],
                        [new DataAdapterProviderSqlPostgreSql(), DataAdapterSqlTextPostgreSql::class],
                        [new DataAdapterProviderSqlSqlite(), DataAdapterSqlText::class],
                        [new DataAdapterProviderSqlSqlSrv(), DataAdapterSqlTextSqlSrv::class]
                    ];
                    foreach($providers as [$provider, $expectedClass]) {
                        if(!($provider->get('email') instanceof $expectedClass)) {
                            return false;
                        }
                    }
                    return true;
                },
            'assert'        =>  function($result) {
                    return ($result === true);
                }
        ],
    '3107' => [
            'description'   =>  "DataAdapterProvider: PostgreSQL-specific SQL adapters",
            'act'           =>  function () {
                    $provider = new DataAdapterProviderSqlPostgreSql();
                    $boolean = $provider->get('number/boolean');
                    $binary = $provider->get('binary');
                    $datetime = $provider->get('datetime');
                    $real = $provider->get('number/real:10.2');
                    $text = $provider->get('text/plain:128');
                    return [
                        $boolean->castOutType(),
                        $boolean->adaptIn('t', 'number/boolean'),
                        $boolean->adaptIn('f', 'number/boolean'),
                        $binary->castOutType(),
                        $binary->adaptIn('\\x4142', 'binary'),
                        $datetime->castOutType(),
                        $real->castOutType('number/real:10.2'),
                        $text->castOutType('text/plain:128')
                    ];
                },
            'assert'        =>  function($result) {
                    return ($result === [
                        'BOOLEAN',
                        true,
                        false,
                        'BYTEA',
                        'AB',
                        'TIMESTAMP WITHOUT TIME ZONE',
                        'NUMERIC(12,2)',
                        'VARCHAR(128)'
                    ]);
                }
        ],

    // Adaptation tests
    '4001' => [
            'description'   =>  "JSON adapter IN - number/real",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptIn(1.5, 'number/real');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result == 1.5);
                }
        ],
    '4002' => [
            'description'   =>  "JSON adapter IN - number/boolean",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptIn('true', 'number/boolean');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === true);
                }
        ],
    '4003' => [
            'description'   =>  "JSON adapter IN - number/natural",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptIn('2', 'number/natural');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === 2);
                }
        ],
    '4004' => [
            'description'   =>  "JSON adapter IN - number/integer",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptIn('-2', 'number/integer');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === -2);
                }
        ],
    '4005' => [
            'description'   =>  "JSON adapter IN - time",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptIn('10:00', 'time');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result == 36000);
                }
        ],
    '4006' => [
            'description'   =>  "JSON adapter IN - date",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptIn('2018-12-10T13:49:51.141Z', 'date');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result == 1544400000);
                }
        ],
    '4007' => [
            'description'   =>  "JSON adapter IN - datetime",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptIn('2018-12-10T13:49:51.141Z', 'date/datetime');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result == 1544449791);
                }
        ],
    '4008' => [
            'description'   =>  "JSON adapter IN - array (1)",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptIn('[1,2,3,4]', 'array');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === [1, 2, 3, 4]);
                }
        ],
    '4009' => [
            'description'   =>  "JSON adapter IN - array (2)",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptIn('["a b","ba","cd"]', 'array');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === ['a b', 'ba', 'cd']);
                }
        ],
    '4010' => [
            'description'   =>  "JSON adapter IN - array (3)",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptIn('{a:test, b:test2, c:foo}', 'array');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === ['a' => 'test', 'b' => 'test2', 'c' => 'foo']);
                }
        ],
    '4011' => [
            'description'   =>  "JSON adapter IN - array (3)",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptIn('{"a":"test 1", "b":"test 2", "c":foo}', 'array');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === ['a' => 'test 1', 'b' => 'test 2', 'c' => 'foo']);
                }
        ],
    '4012' => [
            'description'   =>  "JSON adapter IN - phone normalization",
            'act'           =>  function () {
                    $adapter = new DataAdapterJson();
                    return [
                        $adapter->adaptIn('+32 (478) 45.67.89', 'phone'),
                        $adapter->adaptIn('0032 478 45 67 89', 'phone'),
                        $adapter->adaptIn('0478/45.67.89', UsageFactory::create('phone')),
                        $adapter->adaptIn('+32 PHONE', 'phone'),
                        $adapter->adaptIn(null, 'phone')
                    ];
                },
            'assert'        =>  function($result) {
                    return ($result === [
                        '+32478456789',
                        '0032478456789',
                        '0478456789',
                        '+32PHONE',
                        null
                    ]);
                }
        ],
    '4013' => [
            'description'   =>  "JSON adapter IN - email normalization",
            'act'           =>  function () {
                    $adapter = new DataAdapterJson();
                    return [
                        $adapter->adaptIn(' User.Name+tag@Example.com ', 'email'),
                        $adapter->adaptIn(null, UsageFactory::create('email'))
                    ];
                },
            'assert'        =>  function($result) {
                    return ($result === ['User.Name+tag@Example.com', null]);
                }
        ],
    '4014' => [
            'description'   =>  "TXT adapter IN - phone normalization",
            'act'           =>  function () {
                    $adapter = new DataAdapterTxt();
                    return [
                        $adapter->adaptIn("+32\t(478) 45-67/89", 'phone'),
                        $adapter->adaptIn(null, 'phone')
                    ];
                },
            'assert'        =>  function($result) {
                    return ($result === ['+32478456789', null]);
                }
        ],
    '4015' => [
            'description'   =>  "TXT adapter IN - email normalization",
            'act'           =>  function () {
                    $adapter = new DataAdapterTxt();
                    return [
                        $adapter->adaptIn(' User.Name+tag@Example.com ', UsageFactory::create('email')),
                        $adapter->adaptIn(null, 'email')
                    ];
                },
            'assert'        =>  function($result) {
                    return ($result === ['User.Name+tag@Example.com', null]);
                }
        ],
    '4101' => [
            'description'   =>  "JSON adapter OUT - number/real",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptOut(1.5, 'number/real');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result == 1.5);
                }
        ],
    '4102' => [
            'description'   =>  "JSON adapter OUT - number/boolean",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptOut(1, 'number/boolean');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === true);
                }
        ],
    '4103' => [
            'description'   =>  "JSON adapter OUT - number/natural",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptOut(2, 'number/natural');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === 2);
                }
        ],
    '4104' => [
            'description'   =>  "JSON adapter OUT - number/integer",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptOut(-2, 'number/integer');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === -2);
                }
        ],
    '4105' => [
            'description'   =>  "JSON adapter OUT - amount/money",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptOut(1.95435, 'amount/money');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === 1.9544);
                }
        ],
    '4106' => [
            'description'   =>  "JSON adapter OUT - number/real",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptOut(1.955356, 'number/real:5');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === 1.95536);
                }
        ],

    '4107' => [
            'description'   =>  "JSON adapter OUT - time",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptOut(36000, 'time');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === '10:00:00');
                }
        ],
    '4108' => [
            'description'   =>  "JSON adapter OUT - datetime",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptOut(1699907585, 'datetime');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === '2023-11-13T20:33:05+00:00');
                }
        ],
    '4109' => [
            'description'   =>  "JSON adapter OUT - date",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptOut(1699907585, 'date');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === '2023-11-13T00:00:00+00:00');
                }
        ],
    '4110' => [
            'description'   =>  "JSON adapter OUT - array",
            'arrange'       =>  function () {
                    $providers = eQual::inject(['adapt']);
                    /** @var \equal\data\adapt\DataAdapterProvider $dap */
                    $dap = $providers['adapt'];
                    $adapter = $dap->get('json');
                    return $adapter;
                },
            'act'           =>  function ($jsonAdapter) {
                    $result = $jsonAdapter->adaptOut(['a', 'b', 'c' => 'ok'], 'array');
                    return $result;
                },
            'assert'        =>  function($result) {
                    return ($result === ['a', 'b', 'c' => 'ok']);
                }
        ],
    '4111' => [
            'description'   =>  "SQL adapter OUT - password hashes clear value",
            'arrange'       =>  function () {
                    return new DataAdapterSqlText();
                },
            'act'           =>  function ($sqlAdapter) {
                    return $sqlAdapter->adaptOut('secure_password', 'password');
                },
            'assert'        =>  function($result) {
                    return (substr($result, 0, 4) === '$2y$' && password_verify('secure_password', $result));
                }
        ],
    '4112' => [
            'description'   =>  "SQL adapter OUT - password keeps encrypted value",
            'arrange'       =>  function () {
                    return [
                        new DataAdapterSqlText(),
                        password_hash('secure_password', PASSWORD_BCRYPT)
                    ];
                },
            'act'           =>  function ($params) {
                    [$sqlAdapter, $hash] = $params;
                    return [
                        $hash,
                        $sqlAdapter->adaptOut($hash, 'password')
                    ];
                },
            'assert'        =>  function($result) {
                    return ($result[1] === $result[0]);
                }
        ],
    '4113' => [
            'description'   =>  "TXT adapter OUT - phone",
            'act'           =>  function () {
                    $adapter = new DataAdapterTxt();
                    return [
                        $adapter->adaptOut('+32489532419', 'phone'),
                        $adapter->adaptOut(null, 'phone')
                    ];
                },
            'assert'        =>  function($result) {
                    return ($result === [
                        DataFormatter::format('+32489532419', 'phone'),
                        null
                    ]);
                }
        ],
    '4114' => [
            'description'   =>  "TXT adapter OUT - email",
            'act'           =>  function () {
                    $adapter = new DataAdapterTxt();
                    return [
                        $adapter->adaptOut('User.Name+tag@Example.com', UsageFactory::create('email')),
                        $adapter->adaptOut(null, 'email')
                    ];
                },
            'assert'        =>  function($result) {
                    return ($result === ['User.Name+tag@Example.com', null]);
                }
        ],
    '4115' => [
            'description'   =>  "JSON adapter OUT - canonical phone",
            'act'           =>  function () {
                    $adapter = new DataAdapterJson();
                    return [
                        $adapter->adaptOut('+32478456789', 'phone'),
                        $adapter->adaptOut(null, 'phone')
                    ];
                },
            'assert'        =>  function($result) {
                    return ($result === [
                        '+32478456789',
                        null
                    ]);
                }
        ],
    '4116' => [
            'description'   =>  "JSON adapter OUT - canonical email",
            'act'           =>  function () {
                    $adapter = new DataAdapterJson();
                    return [
                        $adapter->adaptOut('User.Name+tag@Example.com', UsageFactory::create('email')),
                        $adapter->adaptOut(null, 'email')
                    ];
                },
            'assert'        =>  function($result) {
                    return ($result === ['User.Name+tag@Example.com', null]);
                }
        ],
    '4117' => [
            'description'   =>  "Usage validation after phone adaptation",
            'act'           =>  function () {
                    $adapter = new DataAdapterJson();
                    $phoneUsage = UsageFactory::create('phone');
                    $phone = $adapter->adaptIn('+32 (478) 45.67.89', $phoneUsage);
                    $phoneConstraint = $phoneUsage->getConstraints()['invalid_phone']['function'];
                    return $phoneConstraint($phone);
                },
            'assert'        =>  function($result) {
                    return ($result === true);
                }
        ],
    '4118' => [
            'description'   =>  "Usage validation after email adaptation",
            'act'           =>  function () {
                    $adapter = new DataAdapterJson();
                    $emailUsage = UsageFactory::create('email');
                    $email = $adapter->adaptIn(' User.Name+tag@Example.com ', $emailUsage);
                    $emailConstraint = $emailUsage->getConstraints()['invalid_email']['function'];
                    return $emailConstraint($email);
                },
            'assert'        =>  function($result) {
                    return ($result === true);
                }
        ],
    '4119' => [
            'description'   =>  "DataFormatter: direct phone formatting compatibility",
            'act'           =>  function () {
                    return DataFormatter::format('+32489532419', 'phone');
                },
            'assert'        =>  function($result) {
                    return ($result === '+32 489 53 24 19');
                }
        ],
    '4120' => [
            'description'   =>  "SQL text adapter - canonical phone",
            'act'           =>  function () {
                    $adapter = new DataAdapterSqlText();
                    return [
                        $adapter->adaptIn('+32478456789', 'phone'),
                        $adapter->adaptOut('+32478456789', 'phone'),
                        $adapter->adaptOut(null, 'phone')
                    ];
                },
            'assert'        =>  function($result) {
                    return ($result === [
                        '+32478456789',
                        '+32478456789',
                        null
                    ]);
                }
        ],
    '4121' => [
            'description'   =>  "SQL text adapter - canonical email",
            'act'           =>  function () {
                    $adapter = new DataAdapterSqlText();
                    return [
                        $adapter->adaptIn('User.Name+tag@Example.com', 'email'),
                        $adapter->adaptOut('User.Name+tag@Example.com', 'email'),
                        $adapter->adaptOut(null, 'email')
                    ];
                },
            'assert'        =>  function($result) {
                    return ($result === [
                        'User.Name+tag@Example.com',
                        'User.Name+tag@Example.com',
                        null
                    ]);
                }
        ],
    '4122' => [
            'description'   =>  'Usage Factory: supported secret subtypes',
            'act'           =>  function () {
                    $usages = [
                        'secret',
                        'secret/password',
                        'secret/token',
                        'secret/api-key',
                        'secret/private-key'
                    ];
                    foreach($usages as $usage_name) {
                        $usage = UsageFactory::create($usage_name);
                        if(!($usage instanceof UsageSecret) || $usage->getType() !== 'secret') {
                            return false;
                        }
                    }
                    return true;
                },
            'assert'        =>  function($result) {
                    return ($result === true);
                }
        ],
    '4123' => [
            'description'   =>  'Usage Secret: string and clear-value length constraints without password complexity',
            'act'           =>  function () {
                    $usage = UsageFactory::create('secret/password:8');
                    $constraints = $usage->getConstraints();
                    return [
                        $constraints['invalid_secret_type']['function']('weak'),
                        $constraints['invalid_secret_type']['function'](1234),
                        $constraints['size_exceeded']['function']('12345678'),
                        $constraints['size_exceeded']['function']('123456789')
                    ];
                },
            'assert'        =>  function($result) {
                    return ($result === [true, false, true, false]);
                }
        ],
    '4124' => [
            'description'   =>  'DataAdapter providers: password and secret usages use text adapters',
            'act'           =>  function () {
                    $providers = [
                        [new DataAdapterProviderJson(), DataAdapterJsonText::class],
                        [new DataAdapterProviderTxt(), DataAdapterTxtText::class],
                        [new DataAdapterProviderSqlMySql(), DataAdapterSqlTextMySql::class],
                        [new DataAdapterProviderSqlPostgreSql(), DataAdapterSqlTextPostgreSql::class],
                        [new DataAdapterProviderSqlSqlite(), DataAdapterSqlText::class],
                        [new DataAdapterProviderSqlSqlSrv(), DataAdapterSqlTextSqlSrv::class]
                    ];
                    foreach($providers as [$provider, $expected_class]) {
                        foreach(['password/nist', 'secret/private-key'] as $usage) {
                            if(!($provider->get($usage) instanceof $expected_class)) {
                                return false;
                            }
                        }
                    }
                    return true;
                },
            'assert'        =>  function($result) {
                    return ($result === true);
                }
        ],
    '4125' => [
            'description'   =>  'Password and secret adapters: JSON and TXT inputs stay strings and outputs are redacted',
            'act'           =>  function () {
                    $json_adapter = new DataAdapterJson();
                    $txt_adapter = new DataAdapterTxt();
                    return [
                        $json_adapter->adaptIn(' clear value ', 'secret/token'),
                        $txt_adapter->adaptIn(' clear value ', 'secret/api-key'),
                        $json_adapter->adaptIn(' clear value ', 'password/nist'),
                        $txt_adapter->adaptIn(' clear value ', 'password/enisa'),
                        $json_adapter->adaptOut('clear value', 'secret/token'),
                        $txt_adapter->adaptOut('clear value', 'secret/api-key'),
                        $json_adapter->adaptOut('clear value', 'password/nist'),
                        $txt_adapter->adaptOut('clear value', 'password/enisa')
                    ];
                },
            'assert'        =>  function($result) {
                    return ($result === [
                        ' clear value ',
                        ' clear value ',
                        ' clear value ',
                        ' clear value ',
                        '[redacted]',
                        '[redacted]',
                        '[redacted]',
                        '[redacted]'
                    ]);
                }
        ],
    '4126' => [
            'description'   =>  'SQL secret adapter: authenticated non-deterministic round trip',
            'act'           =>  function () {
                    if(
                        !function_exists('sodium_crypto_secretbox')
                        || !defined('CIPHER_KEY')
                        || strlen((string) constant('CIPHER_KEY')) === 0
                    ) {
                        return true;
                    }
                    $adapter = new DataAdapterSqlText();
                    $first = $adapter->adaptOut('clear value', 'secret/api-key');
                    $second = $adapter->adaptOut('clear value', 'secret/api-key');
                    $prefix = '$eq$1$';
                    $envelope = substr($first, strlen($prefix));
                    [$key_id, $encoded_payload] = explode('$', $envelope, 2);
                    $payload = base64_decode($encoded_payload, true);
                    $nonce = substr($payload, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
                    $ciphertext = substr($payload, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
                    $key = hex2bin(constant('CIPHER_KEY'));
                    return $first !== $second
                        && strpos($first, $prefix) === 0
                        && $key_id === md5($key)
                        && sodium_crypto_secretbox_open($ciphertext, $nonce, $key) === 'clear value'
                        && $adapter->adaptIn($first, 'secret/api-key') === 'clear value'
                        && $adapter->adaptIn($second, 'secret/api-key') === 'clear value';
                },
            'assert'        =>  function($result) {
                    return ($result === true);
                }
        ],
    '4127' => [
            'description'   =>  'SQL secret adapter: plaintext storage payload is rejected',
            'act'           =>  function () {
                    if(
                        !function_exists('sodium_crypto_secretbox')
                        || !defined('CIPHER_KEY')
                        || strlen((string) constant('CIPHER_KEY')) === 0
                    ) {
                        return true;
                    }
                    try {
                        (new DataAdapterSqlText())->adaptIn('clear value', 'secret');
                    }
                    catch(\Exception $e) {
                        return $e->getMessage() === 'invalid_secret_payload';
                    }
                    return false;
                },
            'assert'        =>  function($result) {
                    return ($result === true);
                }
        ],
    '4128' => [
            'description'   =>  'SQL secret adapter: authenticated payload tampering is rejected',
            'act'           =>  function () {
                    if(
                        !function_exists('sodium_crypto_secretbox')
                        || !defined('CIPHER_KEY')
                        || strlen((string) constant('CIPHER_KEY')) === 0
                    ) {
                        return true;
                    }
                    $adapter = new DataAdapterSqlText();
                    $payload = $adapter->adaptOut('clear value', 'secret/private-key');
                    $offset = strrpos($payload, '$') + 1;
                    $payload[$offset] = $payload[$offset] === 'A' ? 'B' : 'A';
                    try {
                        $adapter->adaptIn($payload, 'secret/private-key');
                    }
                    catch(\Exception $e) {
                        return $e->getMessage() === 'secret_decryption_failed';
                    }
                    return false;
                },
            'assert'        =>  function($result) {
                    return ($result === true);
                }
        ],
    '4129' => [
            'description'   =>  'SQL secret storage: providers select text column types based on usage length',
            'act'           =>  function () {
                    $usage = UsageFactory::create('secret/private-key');
                    return [
                        (new DataAdapterSqlTextMySql())->castOutType($usage),
                        (new DataAdapterSqlTextPostgreSql())->castOutType($usage),
                        (new DataAdapterSqlText())->castOutType($usage),
                        (new DataAdapterSqlTextSqlSrv())->castOutType($usage)
                    ];
                },
            'assert'        =>  function($result) {
                    return ($result === ['TEXT', 'VARCHAR(65000)', 'TEXT', 'nvarchar(max)']);
                }
        ],
    '4130' => [
            'description'   =>  'Cipher key: value is a 32-byte hexadecimal representation',
            'act'           =>  function () {
                    if(!defined('CIPHER_KEY')) {
                        return false;
                    }
                    $secret_key = constant('CIPHER_KEY');
                    if(
                        !is_string($secret_key)
                        || strlen($secret_key) !== 64
                        || !ctype_xdigit($secret_key)
                    ) {
                        return false;
                    }
                    $key = hex2bin($secret_key);
                    return $key !== false && strlen($key) === 32;
                },
            'assert'        =>  function($result) {
                    return ($result === true);
                }
        ],
    '4131' => [
            'description'   =>  'SQL secret adapter: malformed key identifiers are rejected',
            'act'           =>  function () {
                    if(
                        !function_exists('sodium_crypto_secretbox')
                        || !defined('CIPHER_KEY')
                        || strlen((string) constant('CIPHER_KEY')) === 0
                    ) {
                        return true;
                    }
                    $adapter = new DataAdapterSqlText();
                    $payload = $adapter->adaptOut('clear value', 'secret/api-key');
                    $encoded_payload = substr($payload, strrpos($payload, '$') + 1);

                    foreach([
                        '',
                        str_repeat('a', 31),
                        str_repeat('a', 33),
                        str_repeat('g', 32),
                        str_repeat('A', 32)
                    ] as $key_id) {
                        try {
                            $adapter->adaptIn('$eq$1$' . $key_id . '$' . $encoded_payload, 'secret/api-key');
                            return false;
                        }
                        catch(\Exception $e) {
                            if(
                                $e->getMessage() !== 'invalid_secret_payload'
                                || $e->getCode() !== EQ_ERROR_INVALID_PARAM
                            ) {
                                return false;
                            }
                        }
                    }

                    return true;
                },
            'assert'        =>  function($result) {
                    return ($result === true);
                }
        ],
    '4132' => [
            'description'   =>  'SQL secret adapter: key identifier mismatch is reported before decryption',
            'act'           =>  function () {
                    if(
                        !function_exists('sodium_crypto_secretbox')
                        || !defined('CIPHER_KEY')
                        || strlen((string) constant('CIPHER_KEY')) === 0
                    ) {
                        return true;
                    }
                    $adapter = new DataAdapterSqlText();
                    $payload = $adapter->adaptOut('clear value', 'secret/api-key');
                    $offset = strlen('$eq$1$');
                    $payload[$offset] = $payload[$offset] === '0' ? '1' : '0';
                    try {
                        $adapter->adaptIn($payload, 'secret/api-key');
                    }
                    catch(\Exception $e) {
                        return $e->getMessage() === 'secret_key_mismatch'
                            && $e->getCode() === EQ_ERROR_INVALID_CONFIG;
                    }
                    return false;
                },
            'assert'        =>  function($result) {
                    return ($result === true);
                }
        ],
    '4133' => [
            'description'   =>  'SQL secret adapter: legacy payloads are rejected',
            'act'           =>  function () {
                    if(
                        !function_exists('sodium_crypto_secretbox')
                        || !defined('CIPHER_KEY')
                        || strlen((string) constant('CIPHER_KEY')) === 0
                    ) {
                        return true;
                    }
                    $key = hex2bin(constant('CIPHER_KEY'));
                    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
                    $payload = 'eqsecret:v1:' . base64_encode(
                        $nonce . sodium_crypto_secretbox('clear value', $nonce, $key)
                    );
                    try {
                        (new DataAdapterSqlText())->adaptIn($payload, 'secret/api-key');
                    }
                    catch(\Exception $e) {
                        return $e->getMessage() === 'invalid_secret_payload'
                            && $e->getCode() === EQ_ERROR_INVALID_PARAM;
                    }
                    return false;
                },
            'assert'        =>  function($result) {
                    return ($result === true);
                }
        ]
];
