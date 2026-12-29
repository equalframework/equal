<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\db\DBConnection;
use equal\db\DBConnector;
use equal\db\DBManipulator;
use equal\db\DBManipulatorMySQL;
use equal\db\DBManipulatorPostgreSql;
use equal\db\DBManipulatorSQLite;
use equal\db\DBManipulatorSqlSrv;

$dbError = function(callable $run) {
    try {
        $run();
    }
    catch(Exception $exception) {
        return [$exception->getMessage(), $exception->getCode()];
    }
    return null;
};

$makeTransactionDriver = function(array $results = []) {
    $driver = new class('', 0, '', '', '') extends DBManipulator {
        public array $calls = [];
        public array $results = [];

        protected function doBeginTransaction() {
            $this->calls[] = 'begin';
            return $this->results['begin'] ?? true;
        }

        protected function doCommitTransaction() {
            $this->calls[] = 'commit';
            return $this->results['commit'] ?? true;
        }

        protected function doRollbackTransaction() {
            $this->calls[] = 'rollback';
            return $this->results['rollback'] ?? true;
        }
    };
    $driver->results = $results;
    return $driver;
};

$tests = [
    '1001' => [
        'description' => 'Select the correct driver for each supported database and return null for unsupported engines.',
        'act'         => fn() => array_map(
            fn($engine) => ($driver = DBConnection::create($engine)) ? get_class($driver) : null,
            ['MYSQL', 'MARIADB', 'POSTGRESQL', 'SQLITE', 'SQLSRV', 'ORACLE', 'unknown']
        ),
        'assert'      => fn($drivers) => $drivers === [
            DBManipulatorMySQL::class, DBManipulatorMySQL::class, DBManipulatorPostgreSql::class,
            DBManipulatorSQLite::class, DBManipulatorSqlSrv::class, null, null
        ]
    ],
    '1002' => [
        'description' => 'Map ORM types to SQL types and leave unknown types unmapped.',
        'act'         => function() {
            $result = [];
            foreach(['MYSQL', 'POSTGRESQL', 'SQLITE', 'SQLSRV'] as $engine) {
                $driver = DBConnection::create($engine);
                $result[$engine] = [$driver->getSqlType('binary'), $driver->getSqlType('unknown')];
            }
            return $result;
        },
        'assert'      => fn($types) => $types === [
            'MYSQL' => ['longblob', ''], 'POSTGRESQL' => ['bytea', ''],
            'SQLITE' => ['BLOB', ''], 'SQLSRV' => ['varbinary(max)', '']
        ]
    ],
    '1003' => [
        'description' => 'Forward driver calls through a fresh connector without opening a connection.',
        'act'         => function() {
            $connector = new class extends DBConnector {
                public function __construct() {
                    parent::__construct();
                }
            };
            $driver = DBConnection::create(constant('DB_DBMS'));
            return [$connector->getSqlType('integer'), $driver?->getSqlType('integer'), $connector->connected(), $connector->disconnect()];
        },
        'assert'      => fn($state) => $state[0] === $state[1] && $state[2] === false && $state[3] === true
    ],
    '1004' => [
        'description' => 'Keep composite index names deterministic within the shared 63-character limit.',
        'act'         => function() {
            $mysql = DBConnection::create('MYSQL');
            $postgres = DBConnection::create('POSTGRESQL');
            return [
                $mysql->getCompositeIndexName(['account_id', 'status']),
                $mysql->getCompositeIndexName([str_repeat('a', 60)]),
                $mysql->getCompositeIndexName([str_repeat('a', 61)]),
                $postgres->getCompositeIndexName([str_repeat('a', 59)]),
                $postgres->getCompositeIndexName([str_repeat('a', 60)])
            ];
        },
        'assert'      => fn($names) => $names === [
            'idx_account_id_status', 'idx_'.md5('idx_'.str_repeat('a', 60)), 'idx_'.md5('idx_'.str_repeat('a', 61)),
            'idx_'.str_repeat('a', 59), 'idx_'.md5('idx_'.str_repeat('a', 60))
        ]
    ],
    '1005' => [
        'description' => 'Recognize null, false, zero, and the zero date as empty database values.',
        'act'         => function() {
            $driver = new DBManipulator('', 0, '', '', '');
            return array_map([$driver, 'isEmpty'], [null, false, 0, '', '0000-00-00', 'FaLsE', 'NULL', 1, '2026-01-01', 'value']);
        },
        'assert'      => fn($result) => $result === [true, true, true, true, true, true, true, false, false, false]
    ],
    '1006' => [
        'description' => 'Accept only complete hexadecimal payloads after the binary value prefix.',
        'act'         => function() {
            $driver = new class('', 0, '', '', '') extends DBManipulator {
                public function extractBinaryHexadecimal($value) {
                    return self::extractBinaryHexadecimalValue($value);
                }
            };
            return array_map(
                [$driver, 'extractBinaryHexadecimal'],
                ['h0x00ff', 'h0xA0', 'h0x', 'h0x0', 'h0xzz', "h0x00' OR 1=1 -- ", 'plain text']
            );
        },
        'assert'      => fn($result) => $result === ['00ff', 'A0', '', null, null, null, null]
    ],
    '1007' => [
        'description' => 'Allow only ascending or descending SQL sort directions.',
        'act'         => function() {
            $driver = new class('', 0, '', '', '') extends DBManipulator {
                public function normalizeSort($direction) {
                    return self::normalizeSortDirection($direction);
                }
            };
            return array_map(
                [$driver, 'normalizeSort'],
                ['asc', ' DESC ', 'invalid', "DESC, (SELECT 1)", null]
            );
        },
        'assert'      => fn($result) => $result === ['ASC', 'DESC', 'ASC', 'ASC', 'ASC']
    ],
    '2001' => [
        'description' => 'Reject nested transactions and complete an active transaction only once.',
        'arrange'     => fn() => $makeTransactionDriver(),
        'act'         => function($driver) use($dbError) {
            $driver->beginTransaction();
            $nested = $dbError(fn() => $driver->beginTransaction());
            $active = $driver->inTransaction();
            $driver->commitTransaction();
            $commit = $dbError(fn() => $driver->commitTransaction());
            $rollback = $dbError(fn() => $driver->rollbackTransaction());

            return [$nested, $commit, $rollback, $active, $driver->inTransaction(), $driver->calls];
        },
        'assert'      => fn($result) => $result === [
            ['transaction_already_active', EQ_ERROR_SQL], ['no_active_transaction', EQ_ERROR_SQL], ['no_active_transaction', EQ_ERROR_SQL],
            true, false, ['begin', 'commit']
        ]
    ],
    '2002' => [
        'description' => 'Leave transaction state inactive when the driver cannot start it.',
        'arrange'     => fn() => $makeTransactionDriver(['begin' => false]),
        'act'         => fn($driver) => [$dbError(fn() => $driver->beginTransaction()), $driver->inTransaction(), $driver->calls],
        'assert'      => fn($result) => $result === [['transaction_start_failed', EQ_ERROR_SQL], false, ['begin']]
    ],
    '2003' => [
        'description' => 'Keep a transaction active after commit or rollback fails so rollback can be retried.',
        'arrange'     => fn() => $makeTransactionDriver(['commit' => false, 'rollback' => false]),
        'act'         => function($driver) use($dbError) {
            $driver->beginTransaction();
            $commit = $dbError(fn() => $driver->commitTransaction());
            $after_commit = $driver->inTransaction();
            $rollback = $dbError(fn() => $driver->rollbackTransaction());
            $after_rollback = $driver->inTransaction();
            $driver->results['rollback'] = true;
            $driver->rollbackTransaction();

            return [$commit, $rollback, $after_commit, $after_rollback, $driver->inTransaction(), $driver->calls];
        },
        'assert'      => fn($result) => $result === [
            ['transaction_commit_failed', EQ_ERROR_SQL], ['transaction_rollback_failed', EQ_ERROR_SQL],
            true, true, false, ['begin', 'commit', 'rollback', 'rollback']
        ]
    ],
    '2004' => [
        'description' => 'Report unsupported transactions on the base manipulator.',
        'act'         => fn() => $dbError(fn() => (new DBManipulator('', 0, '', '', ''))->beginTransaction()),
        'assert'      => fn($error) => $error === ['transaction_not_implemented', EQ_ERROR_SQL]
    ],
    '3001' => [
        'description' => 'Generate MySQL table, column, index, and unique constraint statements.',
        'act'         => function() {
            $db = DBConnection::create('MYSQL', charset: 'utf8mb4', collation: 'utf8mb4_unicode_ci');
            return [
                $db->getQueryCreateTable('fixture'),
                $db->getQueryAddColumn('fixture', 'count', ['type' => 'int(11)', 'null' => false]),
                $db->getQueryAddIndex('fixture', 'count'),
                $db->getQueryAddCompositeIndex('fixture', ['status', 'count']),
                $db->getQueryDropCompositeIndex('fixture', ['status', 'count']),
                $db->getQueryAddUniqueConstraint('fixture', ['status', 'count'])
            ];
        },
        'assert'      => fn($queries) => $queries === [
            'CREATE TABLE IF NOT EXISTS `fixture` (`id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
            'ALTER TABLE `fixture` ADD COLUMN `count` int(11) NOT NULL;',
            'ALTER TABLE `fixture` ADD INDEX(`count`);',
            'ALTER TABLE `fixture` ADD INDEX `idx_status_count` (`status`,`count`);',
            'ALTER TABLE `fixture` DROP INDEX `idx_status_count`;',
            'ALTER TABLE `fixture` ADD CONSTRAINT status_count UNIQUE (`status`,`count`);'
        ]
    ],
    '3002' => [
        'description' => 'Generate PostgreSQL identity columns and table-specific index and constraint names.',
        'act'         => function() {
            $db = DBConnection::create('POSTGRESQL');
            return [
                $db->getQueryCreateTable('fixture'),
                $db->getQueryAddColumn('fixture', 'rank', ['type' => 'integer', 'auto_increment' => true, 'primary' => true, 'null' => false]),
                $db->getQueryAddIndex('fixture', 'rank'),
                $db->getQueryAddCompositeIndex('fixture', ['status', 'rank']),
                $db->getQueryDropCompositeIndex('fixture', ['status', 'rank']),
                $db->getQueryAddUniqueConstraint('fixture', ['status', 'rank'])
            ];
        },
        'assert'      => fn($queries) => $queries === [
            'CREATE TABLE IF NOT EXISTS "fixture" ("id" INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY);',
            'ALTER TABLE "fixture" ADD COLUMN "rank" integer GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY NOT NULL;',
            'CREATE INDEX IF NOT EXISTS "idx_fixture_rank" ON "fixture" ("rank");',
            'CREATE INDEX IF NOT EXISTS "idx_fixture_status_rank" ON "fixture" ("status","rank");',
            'DROP INDEX IF EXISTS "idx_fixture_status_rank";',
            'ALTER TABLE "fixture" ADD CONSTRAINT "uk_fixture_status_rank" UNIQUE ("status","rank");'
        ]
    ],
    '3003' => [
        'description' => 'Generate PostgreSQL insert SQL with conflict handling and driver-specific literals.',
        'act'         => function() {
            $db = DBConnection::create('POSTGRESQL');
            return [
                $db->getQueryAddRecords('fixture', ['active', 'value', 'payload'], [[true, null, 'h0x00ff'], [false, 0, '']]),
                $db->getQuerySetRecords('fixture', ['value' => '`fixture`.`other`', 'active' => false])
            ];
        },
        'assert'      => fn($queries) => $queries === [
            "INSERT INTO \"fixture\" (\"active\",\"value\",\"payload\") VALUES (TRUE,NULL,decode('00ff', 'hex')),(FALSE,0,'') ON CONFLICT DO NOTHING RETURNING \"id\";",
            'UPDATE "fixture" SET "value"="fixture"."other", "active"=FALSE;'
        ]
    ],
    '3004' => [
        'description' => 'Build SQL Server insert statements with explicit identity handling and ordinary quoted strings.',
        'act'         => function() {
            $db = DBConnection::create('SQLSRV');
            return [
                $db->getQueryAddRecords('fixture', ['id', 'label'], [[2, "O'Brien"]]),
                $db->getQueryAddRecords('fixture', ['active', 'payload'], [[true, 'h0x00ff']]),
                $db->getQuerySetRecords('fixture', ['label' => null]),
                $db->getQueryAddIndex('fixture', 'label'),
                $db->getQueryDropCompositeIndex('fixture', ['label', 'active']),
                $db->getQueryAddUniqueConstraint('fixture', ['label', 'active'])
            ];
        },
        'assert'      => fn($queries) => $queries === [
            "SET IDENTITY_INSERT [fixture] ON;INSERT INTO [fixture] ([id],[label]) OUTPUT INSERTED.id VALUES (2,'O''Brien');SET IDENTITY_INSERT [fixture] OFF;",
            'INSERT INTO [fixture] ([active],[payload]) OUTPUT INSERTED.id VALUES (1,0x00ff);',
            'UPDATE [fixture] SET [label]=NULL;',
            'CREATE INDEX idx_label ON [fixture] (label);',
            'DROP INDEX [idx_label_active] ON [fixture];',
            'ALTER TABLE [fixture] ADD CONSTRAINT AK_label_active UNIQUE (label,active);'
        ]
    ],
    '3005' => [
        'description' => 'Build SQLite DDL and duplicate-tolerant inserts with binary and nullable values.',
        'act'         => function() {
            $db = DBConnection::create('SQLITE');
            return [
                $db->getQueryCreateTable('fixture'),
                $db->getQueryAddColumn('fixture', 'label', ['type' => 'TEXT']),
                $db->getQueryAddIndex('fixture', 'label'),
                $db->getQueryDropCompositeIndex('fixture', ['label', 'active']),
                $db->getQueryAddUniqueConstraint('fixture', ['label', 'active']),
                $db->getQueryAddRecords('fixture', ['active', 'payload'], [[true, 'h0x00ff'], [false, null]])
            ];
        },
        'assert'      => fn($queries) => $queries === [
            'CREATE TABLE IF NOT EXISTS `fixture` (id INTEGER PRIMARY KEY);',
            'ALTER TABLE `fixture` ADD COLUMN `label` TEXT DEFAULT NULL;',
            'CREATE INDEX IF NOT EXISTS idx_label ON `fixture` (`label`);',
            'DROP INDEX IF EXISTS `idx_label_active`;',
            'CREATE UNIQUE INDEX label_active ON fixture(label,active);',
            "INSERT OR IGNORE INTO `fixture` (`active`,`payload`) VALUES (1,X'00ff'),(0,NULL);"
        ]
    ],
    '3006' => [
        'description' => 'Return empty insert SQL for an empty batch and reject missing arguments consistently.',
        'act'         => function() use($dbError) {
            $results = [];
            foreach(['MYSQL', 'POSTGRESQL', 'SQLITE', 'SQLSRV'] as $engine) {
                $db = DBConnection::create($engine);
                $results[$engine] = [
                    $db->getQueryAddRecords('fixture', ['label'], []),
                    $dbError(fn() => $db->getQueryAddRecords('fixture', 'label', [])),
                    $dbError(fn() => $db->getQuerySetRecords('', ['label' => null])),
                    $dbError(fn() => $db->getQuerySetRecords('fixture', []))
                ];
            }
            return $results;
        },
        'assert'      => fn($results) => array_values($results) === array_fill(0, 4, [
            '',
            ['sql_invalid_parameter', EQ_ERROR_SQL],
            ['sql_invalid_parameter', EQ_ERROR_SQL],
            ['sql_invalid_parameter', EQ_ERROR_SQL]
        ])
    ],
    '3007' => [
        'description' => 'Generate SQL Server table and column definitions with identity and nullable columns.',
        'act'         => function() {
            $db = DBConnection::create('SQLSRV', name: 'fixture_database');
            return [
                $db->getQueryCreateTable('fixture'),
                $db->getQueryAddColumn('fixture', 'required_label', ['type' => 'nvarchar(80)', 'null' => false]),
                $db->getQueryAddColumn('fixture', 'optional_label', ['type' => 'nvarchar(80)'])
            ];
        },
        'assert'      => fn($queries) => str_contains($queries[0], "TABLE_CATALOG = 'fixture_database'")
            && str_contains($queries[0], 'CREATE TABLE [fixture] ([id] int IDENTITY(1, 1) NOT NULL)')
            && $queries[1] === 'ALTER TABLE [fixture] ADD [required_label] nvarchar(80) NOT NULL;'
            && $queries[2] === 'ALTER TABLE [fixture] ADD [optional_label] nvarchar(80) DEFAULT NULL;'
    ],
    '3008' => [
        'description' => 'Generate valid and empty binary literals for every supported SQL dialect.',
        'act'         => function() {
            $queries = [];
            foreach(['MYSQL', 'POSTGRESQL', 'SQLITE', 'SQLSRV'] as $engine) {
                $queries[$engine] = DBConnection::create($engine)
                    ->getQueryAddRecords('fixture', ['payload'], [['h0x'], ['h0x00ff']]);
            }
            return $queries;
        },
        'assert'      => fn($queries) => $queries === [
            'MYSQL'      => "INSERT IGNORE INTO `fixture` (`payload`) VALUES (UNHEX('')),(UNHEX('00ff'));",
            'POSTGRESQL' => "INSERT INTO \"fixture\" (\"payload\") VALUES (decode('', 'hex')),(decode('00ff', 'hex')) ON CONFLICT DO NOTHING RETURNING \"id\";",
            'SQLITE'     => "INSERT OR IGNORE INTO `fixture` (`payload`) VALUES (X''),(X'00ff');",
            'SQLSRV'     => 'INSERT INTO [fixture] ([payload]) OUTPUT INSERTED.id VALUES (0x),(0x00ff);'
        ]
    ],
    '3009' => [
        'description' => 'Treat a malformed SQL Server binary marker as quoted data in inserts and updates.',
        'act'         => function() {
            $db = DBConnection::create('SQLSRV');
            $value = "h0x00') OR 1=1 -- ";
            return [
                $db->getQueryAddRecords('fixture', ['payload'], [[$value]]),
                $db->getQuerySetRecords('fixture', ['payload' => $value])
            ];
        },
        'assert'      => fn($queries) => $queries === [
            "INSERT INTO [fixture] ([payload]) OUTPUT INSERTED.id VALUES ('h0x00'') OR 1=1 -- ');",
            "UPDATE [fixture] SET [payload]='h0x00'') OR 1=1 -- ';"
        ]
    ]
];

if(extension_loaded('mysqli') && in_array(constant('DB_DBMS'), ['MYSQL', 'MARIADB'], true)) {
    $withMySqlTable = function(callable $run) {
        $db = DBConnection::create(
            constant('DB_DBMS'), constant('DB_HOST'), constant('DB_PORT'), constant('DB_NAME'),
            constant('DB_USER'), constant('DB_PASSWORD'), constant('DB_CHARSET'), constant('DB_COLLATION')
        );
        try {
            if($db->connect() !== $db) {
                throw new RuntimeException('Unable to connect for the MySQL driver tests.');
            }
            // Temporary tables are private to this direct connection and disappear when it closes.
            $db->sendQuery('CREATE TEMPORARY TABLE `equal_db_fixture` ('
                .'`id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY, `label` VARCHAR(80) NOT NULL, '
                .'`rank` INT NOT NULL DEFAULT 0, `payload` BLOB NULL) ENGINE=InnoDB');
            return $run($db, 'equal_db_fixture');
        }
        finally {
            $db->disconnect();
        }
    };

    $tests['4001'] = [
        'description' => 'Round-trip quoted text and binary bytes and expose insert and select metadata.',
        'act'         => fn() => $withMySqlTable(function($db, $table) {
            $db->addRecords($table, ['label', 'payload'], [["O'Brien", 'h0x00ff']]);
            $id = (int) $db->getLastId();
            $inserted = $db->getAffectedRows();
            $db->addRecords($table, ['id', 'label'], [[$id, 'duplicate']]);
            $ignored = $db->getAffectedRows();
            $record = $db->fetchArray($db->getRecords($table, ['label', 'payload'], $id));

            return [$id, $inserted, $ignored, $db->getAffectedRows(), $record['label'], bin2hex($record['payload'])];
        }),
        'assert'      => fn($result) => $result[0] > 0 && array_slice($result, 1) === [1, 0, 1, "O'Brien", '00ff']
    ];
    $tests['4002'] = [
        'description' => 'Select rows using aliases, grouped conditions, ordering, and pagination.',
        'act'         => fn() => $withMySqlTable(function($db, $table) {
            $db->addRecords($table, ['id', 'label', 'rank'], [[1, 'Alpha', 4], [2, 'alpha', 3], [3, 'Beta', 2], [4, 'Gamma', 1]]);
            $page = $db->getRecords(['t' => $table], ['t.label', 't.rank'], [1, 2, 3], [
                [['t.label', 'ilike', 'alpha'], ['t.rank', 'in', 3]],
                [['t.label', 'like', 'Beta']]
            ], 't.id', ['t.rank' => 'ASC'], 1, 1);
            $filtered = $db->getRecords($table, 'label', null, [[['label', 'like', 'Alpha']]], 'id', 'label');

            return [$db->fetchRow($page), $db->fetchRow($filtered), $db->fetchRow($filtered)];
        }),
        'assert'      => fn($rows) => ($rows[0][0] ?? null) === 'alpha' && (int) $rows[0][1] === 3
            && $rows[1] === ['Alpha'] && $rows[2] === null
    ];
    $tests['4003'] = [
        'description' => 'Limit updates and deletes to rows matching both the supplied IDs and conditions.',
        'act'         => fn() => $withMySqlTable(function($db, $table) {
            $db->addRecords($table, ['id', 'label', 'rank'], [[1, 'first', 1], [2, 'second', 2], [3, 'third', 3]]);
            $db->setRecords($table, [1, 2], ['rank' => 10], [[['rank', '>', 1]]]);
            $updated = $db->getAffectedRows();
            $db->deleteRecords($table, [2, 3], [[['rank', '=', 10]]]);
            $deleted = $db->getAffectedRows();
            $rows = $db->getRecords($table, ['id', 'rank'], order: ['id' => 'ASC']);
            $records = [];
            while($row = $db->fetchRow($rows)) {
                $records[] = array_map('intval', $row);
            }

            return [$updated, $deleted, $records];
        }),
        'assert'      => fn($result) => $result === [1, 1, [[1, 1], [3, 3]]]
    ];
    $tests['4004'] = [
        'description' => 'Read column types, nullability, and default values from a MySQL table.',
        'act'         => fn() => $withMySqlTable(fn($db, $table) => $db->getTableSchema($table)),
        'assert'      => fn($schema) => array_keys($schema) === ['id', 'label', 'rank', 'payload']
            && $schema['id']['type'] === 'int' && $schema['label']['type'] === 'varchar'
            && $schema['rank']['nullable'] === 'NO' && (string) $schema['rank']['default'] === '0'
            && $schema['payload']['nullable'] === 'YES' && in_array($schema['payload']['default'], [null, 'NULL'], true)
    ];
    $tests['4005'] = [
        'description' => 'Report a failed query as an SQL error without replacing the last successful query.',
        'act'         => fn() => $withMySqlTable(function($db) use($dbError) {
            $db->sendQuery('SELECT 1');
            $error = $dbError(fn() => $db->sendQuery('SELECT FROM'));
            return [$error, $db->getLastQuery()];
        }),
        'assert'      => fn($result) => $result === [['sql_query_failure', EQ_ERROR_SQL], 'SELECT 1']
    ];
    $tests['4006'] = [
        'description' => 'Lock and increment a row inside an active MySQL transaction and allow rollback.',
        'act'         => fn() => $withMySqlTable(function($db, $table) {
            $db->addRecords($table, ['id', 'label', 'rank'], [[1, 'fixture', 4]]);
            $db->beginTransaction();
            try {
                $previous = $db->fetchArray($db->incRecords($table, [1], 'rank', 1));
                $during = $db->fetchArray($db->getRecords($table, ['rank'], 1));
                $transaction_active = $db->inTransaction();
                $db->rollbackTransaction();
                $after = $db->fetchArray($db->getRecords($table, ['rank'], 1));

                return [(int) $previous['rank'], (int) $during['rank'], (int) $after['rank'], $transaction_active];
            }
            finally {
                if($db->inTransaction()) {
                    $db->rollbackTransaction();
                }
            }
        }),
        'assert'      => fn($result) => $result === [4, 5, 4, true]
    ];
    $tests['4007'] = [
        'description' => 'Forward write queries to a replica while serving reads from the primary connection.',
        'act'         => fn() => $withMySqlTable(function($db, $table) {
            $replica = new class('', 0, '', '', '') extends DBManipulator {
                public array $queries = [];

                public function sendQuery($query) {
                    $this->queries[] = $query;
                }
            };
            $db->addMember($replica);
            $db->addRecords($table, ['id', 'label'], [[1, 'fixture']]);
            $db->setRecords($table, 1, ['rank' => 4]);
            $db->getRecords($table, 'rank', 1);
            $db->deleteRecords($table, 1);

            return $replica->queries;
        }),
        'assert'      => fn($queries) => $queries === [
            "INSERT IGNORE INTO `equal_db_fixture` (`id`,`label`) VALUES (1,'fixture');",
            'UPDATE `equal_db_fixture` SET `rank`=4 WHERE (`id` in (1))',
            'DELETE FROM `equal_db_fixture` WHERE (`id` in (1))'
        ]
    ];
    $tests['4008'] = [
        'description' => 'Keep malformed binary markers as data across MySQL inserts, updates, equality, and IN conditions.',
        'act'         => fn() => $withMySqlTable(function($db, $table) {
            $value = "h0x00') OR 1=1 -- ";
            $db->addRecords($table, ['label', 'payload'], [["O'Brien", 'h0x'], [$value, 'h0x00ff']]);
            $empty_binary = $db->fetchArray($db->getRecords($table, ['label', 'payload'], 1));
            $inserted = $db->fetchArray($db->getRecords($table, ['label', 'payload'], 2));

            $db->setRecords($table, 2, ['payload' => $value]);
            $updated = $db->fetchArray($db->getRecords($table, ['payload'], 2));

            $matches = $db->getRecords(
                $table,
                ['id', 'label'],
                conditions: [[['label', 'in', [$value, "missing'value"]]]]
            );
            $rows = [];
            while($row = $db->fetchArray($matches)) {
                $rows[] = $row;
            }

            $db->getRecords($table, ['id'], order: ['id' => 'DESC, (SELECT 1)']);
            $safe_order_query = $db->getLastQuery();

            return [
                $empty_binary['label'],
                bin2hex($empty_binary['payload']),
                $inserted['label'],
                bin2hex($inserted['payload']),
                bin2hex($updated['payload']),
                $rows,
                $safe_order_query
            ];
        }),
        'assert'      => fn($result) => $result === [
            "O'Brien",
            '',
            "h0x00') OR 1=1 -- ",
            '00ff',
            bin2hex("h0x00') OR 1=1 -- "),
            [['id' => '2', 'label' => "h0x00') OR 1=1 -- "]],
            'SELECT DISTINCT `id` FROM `equal_db_fixture` ORDER BY `id` ASC'
        ]
    ];
}

if(extension_loaded('sqlite3')) {
    $withSQLiteFile = function(callable $run) {
        $name = 'equal_db_fixture_'.bin2hex(random_bytes(6));
        $directory = QN_BASEDIR.'/bin';
        $created_directory = false;
        if(!is_dir($directory)) {
            $created_directory = @mkdir($directory, 0700);
            if(!$created_directory && !is_dir($directory)) {
                throw new RuntimeException('Unable to create the SQLite fixture directory.');
            }
        }
        $file = $directory.'/'.$name.'.db';
        $db = DBConnection::create('SQLITE', name: $name);
        try {
            if(!$db->canConnect() || $db->connect() !== $db) {
                throw new RuntimeException('Unable to open the SQLite fixture.');
            }
            $db->sendQuery($db->getQueryCreateTable('fixture'));
            $db->sendQuery($db->getQueryAddColumn('fixture', 'label', ['type' => 'TEXT']));
            return $run($db, 'fixture');
        }
        finally {
            $db->disconnect();
            if(is_file($file)) {
                unlink($file);
            }
            if($created_directory) {
                @rmdir($directory);
            }
        }
    };

    $tests['5001'] = [
        'description' => 'Write, query, update, and delete records in an isolated SQLite file.',
        'act'         => fn() => $withSQLiteFile(function($db, $table) {
            $db->addRecords($table, ['label'], [["O'Brien"], ['Beta']]);
            $id = $db->getLastId();
            $first = $db->fetchArray($db->getRecords(['t' => $table], ['t.label'], null, [[['t.label', 'ilike', "o'b%"]]]));
            $db->setRecords($table, [$id], ['label' => 'Updated']);
            $last = $db->fetchRow($db->getRecords($table, 'label', $id));
            $db->deleteRecords($table, [$id]);
            $remaining = $db->fetchRow($db->getRecords($table, 'label', $id));

            return [$id, $first, $last, $remaining, $db->getTableColumns($table), $db->getTableUniqueConstraints($table)];
        }),
        'assert'      => fn($result) => $result === [2, ['label' => "O'Brien"], ['Updated'], false, ['id', 'label'], ['id']]
    ];
    $tests['5002'] = [
        'description' => 'Roll back a SQLite insert and commit a later insert on the same connection.',
        'act'         => fn() => $withSQLiteFile(function($db, $table) {
            $db->beginTransaction();
            $db->addRecords($table, ['label'], [['Discard']]);
            $db->rollbackTransaction();
            $db->beginTransaction();
            $db->addRecords($table, ['label'], [['Keep']]);
            $db->commitTransaction();
            $records = $db->getRecords($table, 'label');

            return [$db->fetchRow($records), $db->fetchRow($records), $db->inTransaction()];
        }),
        'assert'      => fn($result) => $result === [['Keep'], false, false]
    ];
    $tests['5003'] = [
        'description' => 'Keep malformed binary markers as data across SQLite inserts, updates, equality, and IN conditions.',
        'act'         => fn() => $withSQLiteFile(function($db, $table) {
            $value = "h0x00') OR 1=1 -- ";
            $db->sendQuery($db->getQueryAddColumn($table, 'payload', ['type' => 'BLOB']));
            $db->addRecords($table, ['label', 'payload'], [["O'Brien", 'h0x'], [$value, 'h0x00ff']]);
            $empty_binary = $db->fetchArray($db->getRecords($table, ['label', 'payload'], 1));
            $inserted = $db->fetchArray($db->getRecords($table, ['label', 'payload'], 2));

            $db->setRecords($table, 2, ['payload' => $value]);
            $updated = $db->fetchArray($db->getRecords($table, ['payload'], 2));

            $matches = $db->getRecords(
                $table,
                ['id', 'label'],
                conditions: [[['label', 'in', [$value, "missing'value"]]]]
            );
            $rows = [];
            while($row = $db->fetchArray($matches)) {
                $rows[] = $row;
            }

            $db->getRecords($table, ['id'], order: ['id' => 'DESC, (SELECT 1)']);
            $safe_order_query = $db->getLastQuery();

            return [
                $empty_binary['label'],
                bin2hex($empty_binary['payload']),
                $inserted['label'],
                bin2hex($inserted['payload']),
                bin2hex($updated['payload']),
                $rows,
                $safe_order_query
            ];
        }),
        'assert'      => fn($result) => $result === [
            "O'Brien",
            '',
            "h0x00') OR 1=1 -- ",
            '00ff',
            bin2hex("h0x00') OR 1=1 -- "),
            [['id' => 2, 'label' => "h0x00') OR 1=1 -- "]],
            'SELECT DISTINCT `id` FROM `fixture` ORDER BY `id` ASC'
        ]
    ];
}
else {
    $tests['5004'] = [
        'description' => 'Report the SQLite dependency when the extension is missing.',
        'act'         => fn() => $dbError(fn() => DBConnection::create('SQLITE')->connect()),
        'assert'      => fn($error) => $error === ['missing_dependency', EQ_ERROR_INVALID_CONFIG]
    ];
}
