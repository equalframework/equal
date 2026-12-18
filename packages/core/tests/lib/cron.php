<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/
use equal\cron\Scheduler;
use equal\orm\ObjectManager;
use equal\services\Container;

$makeScheduler = function(array $search_results = [], array $tasks = [], array $write_results = []) {
    // Load the same scheduler configuration as the real service.
    eQual::inject(['cron']);

    $orm = new class($search_results, $tasks, $write_results) {
        public array $calls = [];

        public function __construct(
            private array $search_results,
            private array $tasks,
            private array $write_results
        ) {}

        public function search($entity, $domain, $order = [], $offset = 0, $limit = null) {
            $this->calls['search'][] = [$entity, $domain, $order, $offset, $limit];
            if(!$this->search_results) {
                throw new LogicException('Unexpected scheduler search.');
            }
            return array_shift($this->search_results);
        }

        public function read($entity, $ids, $fields) {
            $this->calls['read'][] = [$entity, $ids, $fields];
            return array_intersect_key($this->tasks, array_fill_keys((array) $ids, true));
        }

        public function __call($method, $args) {
            $this->calls[$method][] = $args;
            return $this->write_results[$method] ?? null;
        }
    };

    $container = (new Container())->set('orm', $orm);
    $scheduler = new class($container) extends Scheduler {
        public function __construct(Container $container) {
            parent::__construct($container);
            $this->setContainer($container);
        }
    };
    return [$scheduler, $orm];
};

$withCronAction = function(callable $run) {
    $package = 'cronfixture'.bin2hex(random_bytes(6));
    $directory = QN_BASEDIR.'/packages/'.$package.'/actions';
    if(!mkdir($directory, 0700, true)) {
        throw new RuntimeException('Unable to create the cron test action directory.');
    }

    $action = $directory.'/run.php';
    $container = Container::getInstance();
    $context = $container->get('context');
    $last_context = $GLOBALS['last_context'] ?? null;
    $timezone = date_default_timezone_get();
    try {
        $source = <<<'PHP'
<?php
$request = eQual::inject(['context'])['context']->getHttpRequest();
if($request->get('announce')) {
    echo '{"announcement":{"response":{"content-type":"application/json"}}}';
    return;
}

$body = $request->getBody();
switch($body['mode'] ?? '') {
    case 'error':
        throw new Exception(serialize(['job' => 'sample failure']), EQ_ERROR_INVALID_PARAM);
    case 'large':
        echo json_encode(['payload' => str_repeat('x', 66000)]);
        break;
    default:
        echo json_encode(['received' => $body]);
}
PHP;
        if(file_put_contents($action, $source) === false) {
            throw new RuntimeException('Unable to write the cron test action.');
        }
        $container->set('context', clone $context);
        return $run($package.'_run');
    }
    finally {
        $container->set('context', $context);
        $GLOBALS['last_context'] = $last_context;
        date_default_timezone_set($timezone);
        if(is_file($action)) {
            unlink($action);
        }
        rmdir($directory);
        rmdir(dirname($directory));
    }
};

$cronTask = fn($id, $controller, $moment, $overrides = []) => $overrides + [
    'id' => $id,
    'moment' => $moment,
    'status' => 'idle',
    'is_exclusive' => false,
    'is_recurring' => false,
    'after_execution' => 'keep',
    'controller' => $controller,
    'params' => ''
];

$tests = [

    '0101' => [
            'description'       =>  "Get cron provider.",
            'return'            =>  ['boolean'],
            'expected'          =>  true,
            'test'              =>  function () {
                                        list($params, $providers) = eQual::announce([
                                            'providers' => ['cron']
                                        ]);
                                        return is_callable([$providers['cron'], 'run'], true);
                                    }

        ],
    '0102' => [
            'description'       =>  "Schedule a task.",
            'return'            =>  ['boolean'],
            'expected'          =>  true,
            'test'              =>  function () {
                                        list($params, $providers) = eQual::announce([
                                            'providers' => ['cron']
                                        ]);
                                        /**
                                         * @var \equal\cron\Scheduler $cron
                                        */
                                        $cron = $providers['cron'];
                                        $res = $cron->schedule(
                                            "task.test",
                                            time() +  86400,
                                            'test_test',
                                            [ 'id' => 1, 'lang' => 'fr' ],
                                            recurring: true,
                                            repeat_axis: 'hour',
                                            repeat_step: 2,
                                            is_exclusive: true
                                        );
                                        if($res < 0) {
                                            return false;
                                        }

                                        $orm = ObjectManager::getInstance();
                                        $tasks = $orm->read(
                                            'core\Task',
                                            $res,
                                            ['is_recurring', 'repeat_axis', 'repeat_step', 'is_exclusive']
                                        );
                                        $orm->remove('core\Task', [$res]);

                                        return isset($tasks[$res])
                                            && $tasks[$res]['is_recurring'] === true
                                            && $tasks[$res]['repeat_axis'] === 'hour'
                                            && $tasks[$res]['repeat_step'] === 2
                                            && $tasks[$res]['is_exclusive'] === true;
                                    }

        ],
    '0201' => [
        'description' => 'Schedule a one-off task with serialized arguments and default repeat settings.',
        'act'         => function() use($makeScheduler) {
            [$scheduler, $orm] = $makeScheduler([], [], ['create' => 42]);
            $id = $scheduler->schedule('task.fixture', 1700000000, 'fixture_run', ['id' => 1, 'lang' => 'fr']);

            return [$id, $orm->calls];
        },
        'assert'      => fn($result) => $result === [42, ['create' => [['core\Task', [
            'name' => 'task.fixture',
            'moment' => 1700000000,
            'controller' => 'fixture_run',
            'params' => '{"id":1,"lang":"fr"}',
            'is_recurring' => false,
            'repeat_axis' => 'day',
            'repeat_step' => 1,
            'is_exclusive' => false
        ]]]]]
    ],
    '0202' => [
        'description' => 'Cancel every task with the requested name and return the ORM result.',
        'act'         => function() use($makeScheduler) {
            [$scheduler, $orm] = $makeScheduler([[11, 12]], [], ['remove' => 2]);
            return [$scheduler->cancel('task.fixture'), $orm->calls];
        },
        'assert'      => fn($result) => $result === [2, [
            'search' => [['core\Task', ['name', '=', 'task.fixture'], [], 0, null]],
            'remove' => [['core\Task', [11, 12]]]
        ]]
    ],
    '0203' => [
        'description' => 'Return the unknown-object error when there are no matching tasks to cancel.',
        'act'         => function() use($makeScheduler) {
            [$scheduler, $orm] = $makeScheduler([[]]);
            return [$scheduler->cancel('task.missing'), array_keys($orm->calls)];
        },
        'assert'      => fn($result) => $result === [EQ_ERROR_UNKNOWN_OBJECT, ['search']]
    ],
    '0301' => [
        'description' => 'Select a bounded batch ordered by due time and reset abandoned or timed-out jobs.',
        'act'         => function() use($makeScheduler) {
            $now = time();
            [$scheduler, $orm] = $makeScheduler([[], [11, 12, 13]], [
                11 => ['pid' => 0, 'last_run' => $now + 60],
                12 => ['pid' => getmypid(), 'last_run' => $now + 60],
                13 => ['pid' => getmypid(), 'last_run' => $now - constant('TASK_EXECUTION_TIMEOUT') - 60]
            ]);
            $scheduler->run();

            return [$now, time(), $orm->calls];
        },
        'assert'      => function($result) {
            [$before, $after, $calls] = $result;
            [$entity, $domain, $order, $offset, $limit] = $calls['search'][0];
            return $entity === 'core\Task'
                && $domain[0] === ['is_active', '=', true]
                && $domain[1] === ['status', '=', 'idle']
                && array_slice($domain[2], 0, 2) === ['moment', '<=']
                && $domain[2][2] >= $before && $domain[2][2] <= $after
                && $order === ['moment' => 'asc'] && $offset === 0 && $limit === 10
                && $calls['search'][1][1] === [['status', '=', 'running']]
                && $calls['update'] === [
                    ['core\Task', 11, ['status' => 'idle']],
                    ['core\Task', 13, ['status' => 'idle']]
                ]
                && !isset($calls['create']) && !isset($calls['delete']);
        }
    ],
    '0302' => [
        'description' => 'Leave a selected job untouched when an exclusive task is already running.',
        'act'         => function() use($makeScheduler) {
            [$scheduler, $orm] = $makeScheduler([[], [73]]);
            $scheduler->run([21]);
            return $orm->calls;
        },
        'assert'      => fn($calls) => $calls === [
            'search' => [
                ['core\Task', [['status', '=', 'running']], [], 0, null],
                ['core\Task', [['status', '=', 'running'], ['is_exclusive', '=', true]], [], 0, null]
            ],
            'read' => [['core\Task', [], ['last_run', 'pid']]]
        ]
    ],
    '0303' => [
        'description' => 'Skip missing tasks, busy tasks, exclusive tasks with competing jobs, and tasks moved into the future.',
        'act'         => function() use($makeScheduler, $cronTask) {
            $now = time();
            [$scheduler, $orm] = $makeScheduler([[21, 22, 23, 24], [], [], [73]], [
                22 => $cronTask(22, 'fixture_run', $now - 60, ['status' => 'running']),
                23 => $cronTask(23, 'fixture_run', $now - 60, ['is_exclusive' => true]),
                24 => $cronTask(24, 'fixture_run', $now + 3600)
            ]);
            $scheduler->run();
            return $orm->calls;
        },
        'assert'      => fn($calls) => array_column($calls['read'], 1) === [[], 21, 22, 23, 24]
            && count($calls['search']) === 4 && array_keys($calls) === ['search', 'read']
    ],
    '0401' => [
        'description' => 'Run explicitly selected future tasks, pass decoded parameters, and preserve their schedules.',
        'act'         => fn() => $withCronAction(function($controller) use($makeScheduler, $cronTask) {
            $now = time();
            [$scheduler, $orm] = $makeScheduler([[], []], [
                21 => $cronTask(21, $controller, $now + 3600, ['after_execution' => 'delete', 'params' => '{"label":"fixture"}']),
                22 => $cronTask(22, $controller, $now + 3600, ['after_execution' => 'disable', 'params' => 'invalid JSON'])
            ]);
            $scheduler->run([21, 22]);
            return [$orm->calls, $now, time()];
        }),
        'assert'      => function($result) {
            [$calls, $before, $after] = $result;
            $updates = $calls['update'];
            $logs = array_column($calls['create'], 1);
            return count($updates) === 4 && count($logs) === 2 && !isset($calls['delete'])
                && array_column($logs, 'task_id') === [21, 22]
                && array_column($logs, 'status') === ['success', 'success']
                && json_decode(substr($logs[0]['log'], 5, -6), true) === ['received' => ['label' => 'fixture']]
                && json_decode(substr($logs[1]['log'], 5, -6), true) === ['received' => []]
                && $updates[1] === ['core\Task', 21, ['status' => 'idle']]
                && $updates[3] === ['core\Task', 22, ['status' => 'idle']]
                && $updates[0][2]['status'] === 'running'
                && $updates[0][2]['pid'] === getmypid()
                && $updates[0][2]['last_run'] >= $before && $updates[0][2]['last_run'] <= $after;
        }
    ],
    '0402' => [
        'description' => 'Advance recurring jobs and apply delete, disable, and keep policies to due one-off jobs.',
        'act'         => fn() => $withCronAction(function($controller) use($makeScheduler, $cronTask) {
            $next = time() + 300;
            $previous = $next - 3 * 1800;
            [$scheduler, $orm] = $makeScheduler([[21, 22, 23, 24], [], []], [
                21 => $cronTask(21, $controller, $previous, ['is_recurring' => true, 'repeat_axis' => 'minute', 'repeat_step' => 30]),
                22 => $cronTask(22, $controller, $previous, ['after_execution' => 'delete']),
                23 => $cronTask(23, $controller, $previous, ['after_execution' => 'disable']),
                24 => $cronTask(24, $controller, $previous)
            ]);
            $scheduler->run();
            return [$orm->calls, $next];
        }),
        'assert'      => function($result) {
            [$calls, $next] = $result;
            $schedule_changes = array_values(array_filter($calls['update'], fn($call) => !isset($call[2]['status'])));
            return $schedule_changes === [
                ['core\Task', 21, ['moment' => $next]],
                ['core\Task', 23, ['is_active' => false]]
            ]
                && $calls['delete'] === [['core\Task', 22, false]]
                && array_column(array_column($calls['create'], 1), 'status', 'task_id') === [
                    21 => 'success', 22 => 'success', 23 => 'success', 24 => 'success'
                ];
        }
    ],
    '0403' => [
        'description' => 'Log a controller exception as an error and return the task to idle.',
        'act'         => fn() => $withCronAction(function($controller) use($makeScheduler, $cronTask) {
            [$scheduler, $orm] = $makeScheduler([[], []], [
                21 => $cronTask(21, $controller, time(), ['params' => '{"mode":"error"}'])
            ]);
            $scheduler->run([21]);
            return $orm->calls;
        }),
        'assert'      => function($calls) {
            $log = $calls['create'][0][1] ?? [];
            return ($log['task_id'] ?? null) === 21 && ($log['status'] ?? null) === 'error'
                && json_decode(substr($log['log'], 5, -6), true) === ['job' => 'sample failure']
                && end($calls['update']) === ['core\Task', 21, ['status' => 'idle']];
        }
    ],
    '0404' => [
        'description' => 'Keep the stored task log within its size limit even when a controller returns a large response.',
        'act'         => fn() => $withCronAction(function($controller) use($makeScheduler, $cronTask) {
            [$scheduler, $orm] = $makeScheduler([[], []], [
                21 => $cronTask(21, $controller, time(), ['params' => '{"mode":"large"}'])
            ]);
            $scheduler->run([21]);
            return $orm->calls['create'][0][1] ?? [];
        }),
        'assert'      => fn($log) => ($log['status'] ?? null) === 'success'
            && strlen($log['log']) <= 65000
            && strlen($log['log']) >= 64000
            && str_starts_with($log['log'], '<pre>')
            && str_ends_with($log['log'], '</pre>')
    ]
];
