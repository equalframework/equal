<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use core\Change;
use core\Log;

/** @var \equal\log\Logger $logger */
/** @var \equal\orm\ObjectManager $orm */
['log' => $logger, 'orm' => $orm] = eQual::inject(['log', 'orm']);

$tests = [

    '1001' => [
        'description' => 'Logger persists a Log and its Change when logging is enabled.',
        'act'         => function() use($logger, $orm) {
            if(!constant('LOGGING_ENABLED')) {
                return ['success' => true, 'logging_enabled' => false];
            }

            $action = 'logger.test.' . bin2hex(random_bytes(8));
            $object_class = 'core\test\LoggerProbe';
            $object_id = random_int(1000000000, 2000000000);
            $description = 'Logger integration test';
            $payload = ['field' => 'value'];

            try {
                $logger->log(
                    EQ_ROOT_USER_ID,
                    $action,
                    $object_class,
                    $object_id,
                    $payload,
                    $description
                );

                $log_ids = $orm->search(Log::class, [
                    ['action', '=', $action],
                    ['object_class', '=', $object_class],
                    ['object_id', '=', $object_id]
                ]);

                if(!is_array($log_ids) || count($log_ids) !== 1) {
                    return ['success' => false, 'logging_enabled' => true];
                }

                $log_id = current($log_ids);
                $change_ids = $orm->search(Change::class, ['log_id', '=', $log_id]);

                if(!is_array($change_ids) || count($change_ids) !== 1) {
                    return ['success' => false, 'logging_enabled' => true];
                }

                $change_id = current($change_ids);
                $logs = $orm->read(Log::class, [$log_id], ['action', 'object_class', 'object_id']);
                $changes = $orm->read(Change::class, [$change_id], ['object_class', 'object_id', 'description', 'diff']);

                return [
                    'success' => isset($logs[$log_id], $changes[$change_id])
                        && $logs[$log_id]['action'] === $action
                        && $logs[$log_id]['object_class'] === $object_class
                        && $logs[$log_id]['object_id'] === $object_id
                        && $changes[$change_id]['object_class'] === $object_class
                        && $changes[$change_id]['object_id'] === $object_id
                        && $changes[$change_id]['description'] === $description
                        && json_decode($changes[$change_id]['diff'], true) === $payload,
                    'logging_enabled' => true
                ];
            }
            finally {
                $log_ids = $orm->search(Log::class, [
                    ['action', '=', $action],
                    ['object_class', '=', $object_class],
                    ['object_id', '=', $object_id]
                ]);

                if(is_array($log_ids) && count($log_ids)) {
                    $change_ids = $orm->search(Change::class, ['log_id', 'in', $log_ids]);
                    if(is_array($change_ids) && count($change_ids)) {
                        $orm->remove(Change::class, $change_ids);
                    }
                    $orm->remove(Log::class, $log_ids);
                }
            }
        },
        'assert'      => function($result) {
            return ($result['success'] ?? false) === true;
        }
    ]

];
