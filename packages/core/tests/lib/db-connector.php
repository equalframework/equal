<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\db\DBConnection;
use equal\db\DBConnector;
use equal\db\DBManipulator;

$tests = [
    '1001' => [
        'description' => 'A connector without a driver returns safe defaults when connecting, disconnecting or forwarding a call.',
        'act' => static function() {
            $connector = (new ReflectionClass(DBConnector::class))->newInstanceWithoutConstructor();
            return [$connector->connect(), $connector->disconnect(), $connector->getSqlType('integer')];
        },
        'assert' => static fn($results) => $results === [false, true, null]
    ],
    '1002' => [
        'description' => 'The connector forwards the database selection flag and adds a replica using the configured driver type.',
        'act' => static function() {
            $driver = new class('', 0, '', '', '') extends DBManipulator {
                public array $auto_select = [];

                public function connect($auto_select = true) {
                    $this->auto_select[] = $auto_select;
                    return $auto_select ? $this : false;
                }

                public function disconnect() {
                    return true;
                }

                public function replicaTypes(): array {
                    return array_map('get_class', $this->members);
                }
            };
            $connector = (new ReflectionClass(DBConnector::class))->newInstanceWithoutConstructor();
            (new ReflectionProperty(DBConnector::class, 'connection'))->setValue($connector, $driver);
            $connector->addReplicaMember('unused.test', 3306, 'replica_fixture', 'fixture', '');

            return [
                $connector->connect() === $driver,
                $connector->connect(false),
                $driver->auto_select,
                $driver->replicaTypes(),
                $connector->disconnect()
            ];
        },
        'assert' => static function($results) {
            $configured_driver = DBConnection::create(constant('DB_DBMS'));
            $expected_replicas = $configured_driver ? [get_class($configured_driver)] : [];
            return $results === [true, false, [true, false], $expected_replicas, true];
        }
    ]
];
