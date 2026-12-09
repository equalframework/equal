<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use core\Group;
use core\User;
use core\alert\Message;
use core\alert\MessageModel;
use equal\dispatch\Dispatcher;
use equal\services\Container;

$makeDispatcher = function(array $responses) {
    $orm = new class($responses) {
        public array $calls = [];

        public function __construct(private array $responses) {}

        public function __call($method, $args) {
            $this->calls[] = [$method, ...$args];
            if(empty($this->responses[$method])) {
                throw new LogicException("Unexpected dispatch ORM call: {$method}.");
            }
            return array_shift($this->responses[$method]);
        }
    };

    $container = (new Container())->set('orm', $orm);
    $dispatcher = new class($container) extends Dispatcher {
        public function __construct(Container $container) {
            parent::__construct($container);
            $this->setContainer($container);
        }
    };
    return [$dispatcher, $orm];
};

$withDismissAction = function(callable $run) {
    $package = 'dispatchfixture'.bin2hex(random_bytes(6));
    $directory = QN_BASEDIR.'/packages/'.$package.'/actions';
    if(!mkdir($directory, 0700, true)) {
        throw new RuntimeException('Unable to create the dispatch test action directory.');
    }

    $action = $directory.'/run.php';
    $output = $directory.'/received.json';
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
if(file_put_contents(__DIR__.'/received.json', json_encode($body, JSON_THROW_ON_ERROR)) === false) {
    throw new RuntimeException('Unable to record the dispatch test action input.');
}
if(!empty($body['fail'])) {
    throw new RuntimeException('Fixture controller failed.', EQ_ERROR_INVALID_PARAM);
}
echo '{}';
PHP;
        if(file_put_contents($action, $source) === false) {
            throw new RuntimeException('Unable to write the dispatch test action.');
        }
        $container->set('context', clone $context);
        return $run($package.'_run', $output);
    }
    finally {
        $container->set('context', $context);
        $GLOBALS['last_context'] = $last_context;
        date_default_timezone_set($timezone);
        foreach([$action, $output] as $file) {
            if(is_file($file)) {
                unlink($file);
            }
        }
        rmdir($directory);
        rmdir(dirname($directory));
    }
};

$tests = [
    '1001' => [
        'description' => 'Resolve the dispatcher through the service container.',
        'act'         => fn() => eQual::inject(['dispatch'])['dispatch'] instanceof Dispatcher,
        'assert'      => fn($available) => $available === true
    ],
    '1002' => [
        'description' => 'Validate and create an alert with default options, then reset the target alert field.',
        'act'         => function() use($makeDispatcher) {
            [$dispatcher, $orm] = $makeDispatcher([
                'search' => [[5], []],
                'validate' => [[]],
                'create' => [31],
                'update' => [true],
                'read' => [[5 => ['with_send_email' => false]]]
            ]);
            $dispatcher->emit('fixture.alert', User::class, 19);
            return $orm->calls;
        },
        'assert'      => function($calls) {
            $values = [
                'message_model_id' => 5, 'object_class' => User::class, 'object_id' => 19,
                'severity' => 'notice', 'controller' => null, 'params' => '[]', 'links' => '[]',
                'user_id' => null, 'group_id' => null, 'values' => '[]'
            ];
            return $calls === [
                ['search', MessageModel::class, ['name', '=', 'fixture.alert']],
                ['search', Message::class, [['message_model_id', '=', 5], ['object_class', '=', User::class], ['object_id', '=', 19]]],
                ['validate', Message::class, [], $values, true, true],
                ['create', Message::class, $values],
                ['update', User::class, 19, ['alert' => null]],
                ['read', MessageModel::class, 5, ['with_send_email']]
            ];
        }
    ],
    '1003' => [
        'description' => 'Preserve supplied severity, recipients, links, parameters, and template values when emitting an alert.',
        'act'         => function() use($makeDispatcher) {
            [$dispatcher, $orm] = $makeDispatcher([
                'search' => [[5], []], 'validate' => [[]], 'create' => [31], 'update' => [true], 'read' => [[]]
            ]);
            $dispatcher->emit('fixture.alert', User::class, 19, [
                'severity' => 'important',
                'controller' => 'fixture_run',
                'params' => ['id' => 19],
                'links' => ['[Detail](/fixture/19)'],
                'user_id' => 7,
                'group_id' => 8,
                'values' => ['title' => 'Café']
            ]);
            return $orm->calls[3];
        },
        'assert'      => function($call) {
            [$method, $entity, $values] = $call;
            return $method === 'create' && $entity === Message::class
                && $values['message_model_id'] === 5 && $values['object_class'] === User::class && $values['object_id'] === 19
                && $values['severity'] === 'important' && $values['controller'] === 'fixture_run'
                && $values['user_id'] === 7 && $values['group_id'] === 8
                && json_decode($values['params'], true) === ['id' => 19]
                && json_decode($values['links'], true) === ['[Detail](/fixture/19)']
                && json_decode($values['values'], true) === ['title' => 'Café'];
        }
    ],
    '1004' => [
        'description' => 'Skip duplicate alerts through both the current and legacy methods.',
        'act'         => function() use($makeDispatcher) {
            [$dispatcher, $orm] = $makeDispatcher(['search' => [[5], [31], [5], [31]]]);
            $dispatcher->emit('fixture.alert', User::class, 19);
            $dispatcher->dispatch('fixture.alert', User::class, 19);
            return $orm->calls;
        },
        'assert'      => fn($calls) => $calls === [
            ['search', MessageModel::class, ['name', '=', 'fixture.alert']],
            ['search', Message::class, [['message_model_id', '=', 5], ['object_class', '=', User::class], ['object_id', '=', 19]]],
            ['search', MessageModel::class, ['name', '=', 'fixture.alert']],
            ['search', Message::class, [['message_model_id', '=', 5], ['object_class', '=', User::class], ['object_id', '=', 19]]]
        ]
    ],
    '1005' => [
        'description' => 'Stop after validation rejects an alert through either dispatch method.',
        'act'         => function() use($makeDispatcher) {
            $errors = ['severity' => ['invalid_choice' => 'Invalid severity']];
            [$dispatcher, $orm] = $makeDispatcher(['search' => [[5], [], [5], []], 'validate' => [$errors, $errors]]);
            // use ReflectionMethod to pass static analysis
            (new \ReflectionMethod(Dispatcher::class, 'emit'))->invoke($dispatcher, 'fixture.alert', User::class, 19, ['severity' => 'invalid']);
            $dispatcher->dispatch('fixture.alert', User::class, 19, 'invalid');
            return $orm->calls;
        },
        'assert'      => fn($calls) => array_column($calls, 0) === ['search', 'search', 'validate', 'search', 'search', 'validate']
            && $calls[2][3]['severity'] === 'invalid' && $calls[5][3]['severity'] === 'invalid'
    ],
    '1006' => [
        'description' => 'Warn about unknown message models through both dispatch methods.',
        'act'         => function() use($makeDispatcher) {
            [$dispatcher, $orm] = $makeDispatcher(['search' => [[], []]]);
            $warnings = [];
            $previous_handler = set_error_handler(function($severity, $message, $file, $line) use(&$warnings, &$previous_handler) {
                if($severity === E_USER_WARNING) {
                    $warnings[] = [$severity, $message];
                    return true;
                }
                return $previous_handler ? $previous_handler($severity, $message, $file, $line) : false;
            }, E_USER_WARNING | EQ_REPORT_DEBUG);
            try {
                $dispatcher->emit('missing.emit', User::class, 19);
                $dispatcher->dispatch('missing.dispatch', User::class, 19);
            }
            finally {
                restore_error_handler();
            }
            return [$warnings, $orm->calls];
        },
        'assert'      => fn($result) => $result === [
            [
                [E_USER_WARNING, 'PHP::Unknown alert MessageModel missing.emit'],
                [E_USER_WARNING, 'PHP::Unknown alert MessageModel missing.dispatch']
            ],
            [
                ['search', MessageModel::class, ['name', '=', 'missing.emit']],
                ['search', MessageModel::class, ['name', '=', 'missing.dispatch']]
            ]
        ]
    ],
    '1007' => [
        'description' => 'Create an alert through the legacy positional API and reset the target alert field.',
        'act'         => function() use($makeDispatcher) {
            [$dispatcher, $orm] = $makeDispatcher([
                'search' => [[5], []], 'validate' => [[]], 'create' => [31], 'update' => [true]
            ]);
            $dispatcher->dispatch('legacy.alert', User::class, 19, 'warning', 'legacy_run', ['id' => 19], [], 7);
            return array_slice($orm->calls, 2);
        },
        'assert'      => function($calls) {
            $values = [
                'message_model_id' => 5, 'object_class' => User::class, 'object_id' => 19,
                'severity' => 'warning', 'controller' => 'legacy_run', 'params' => '{"id":19}', 'links' => '[]',
                'user_id' => 7, 'group_id' => null
            ];
            return $calls === [
                ['validate', Message::class, [], $values, true, true],
                ['create', Message::class, $values],
                ['update', User::class, 19, ['alert' => null]]
            ];
        }
    ],
    '1008' => [
        'description' => 'Look up message content and recipients when email is enabled and no recipient has a login address.',
        'act'         => function() use($makeDispatcher) {
            [$dispatcher, $orm] = $makeDispatcher([
                'search' => [[5], []], 'validate' => [[]], 'create' => [31], 'update' => [true],
                'read' => [
                    [5 => ['with_send_email' => true]],
                    [31 => ['label' => 'Fixture alert', 'description' => 'Fixture description']],
                    [7 => ['login' => '']],
                    [8 => ['users_ids.login' => [['login' => null]]]]
                ]
            ]);
            $dispatcher->emit('fixture.alert', User::class, 19, ['user_id' => 7, 'group_id' => 8]);
            return array_slice($orm->calls, 5);
        },
        'assert'      => fn($calls) => $calls === [
            ['read', MessageModel::class, 5, ['with_send_email']],
            ['read', Message::class, 31, ['label', 'description']],
            ['read', User::class, 7, ['login']],
            ['read', Group::class, 8, ['users_ids.login']]
        ]
    ],
    '2001' => [
        'description' => 'Cancel all matching alerts for a given message model and target.',
        'act'         => function() use($makeDispatcher) {
            [$dispatcher, $orm] = $makeDispatcher(['search' => [[5], [31, 32]], 'delete' => [true]]);
            $dispatcher->cancel('fixture.alert', User::class, 19);
            return $orm->calls;
        },
        'assert'      => fn($calls) => $calls === [
            ['search', MessageModel::class, ['name', '=', 'fixture.alert']],
            ['search', Message::class, [['message_model_id', '=', 5], ['object_class', '=', User::class], ['object_id', '=', 19]]],
            ['delete', Message::class, [31, 32], true]
        ]
    ],
    '2002' => [
        'description' => 'Leave alerts untouched when the model or the target alert is missing.',
        'act'         => function() use($makeDispatcher) {
            [$dispatcher, $orm] = $makeDispatcher(['search' => [[], [5], []]]);
            $dispatcher->cancel('missing.alert', User::class, 19);
            $dispatcher->cancel('fixture.alert', User::class, 19);
            return $orm->calls;
        },
        'assert'      => fn($calls) => $calls === [
            ['search', MessageModel::class, ['name', '=', 'missing.alert']],
            ['search', MessageModel::class, ['name', '=', 'fixture.alert']],
            ['search', Message::class, [['message_model_id', '=', 5], ['object_class', '=', User::class], ['object_id', '=', 19]]]
        ]
    ],
    '3001' => [
        'description' => 'Leave storage untouched when a dismissed alert is absent or disappears before it is read.',
        'act'         => function() use($makeDispatcher) {
            [$dispatcher, $orm] = $makeDispatcher(['search' => [[], [32]], 'read' => [[]]]);
            $dispatcher->dismiss(31);
            $dispatcher->dismiss(32);
            return $orm->calls;
        },
        'assert'      => fn($calls) => $calls === [
            ['search', Message::class, ['id', '=', 31]],
            ['search', Message::class, ['id', '=', 32]],
            ['read', Message::class, [32], ['id', 'controller', 'params']]
        ]
    ],
    '3002' => [
        'description' => 'Delete a dismissed alert that has no controller.',
        'act'         => function() use($makeDispatcher) {
            [$dispatcher, $orm] = $makeDispatcher([
                'search' => [[31]], 'read' => [[31 => ['id' => 31, 'controller' => null, 'params' => '']]], 'delete' => [true]
            ]);
            $dispatcher->dismiss(31);
            return $orm->calls;
        },
        'assert'      => fn($calls) => $calls === [
            ['search', Message::class, ['id', '=', 31]],
            ['read', Message::class, [31], ['id', 'controller', 'params']],
            ['delete', Message::class, 31, true]
        ]
    ],
    '3003' => [
        'description' => 'Pass stored parameters to the dismissal action and tolerate a controller failure.',
        'act'         => fn() => $withDismissAction(function($controller, $output) use($makeDispatcher) {
            [$dispatcher, $orm] = $makeDispatcher([
                'search' => [[31], [32]],
                'read' => [
                    [31 => ['id' => 31, 'controller' => $controller, 'params' => '{"label":"first"}']],
                    [32 => ['id' => 32, 'controller' => $controller, 'params' => '{"label":"second","fail":true}']]
                ],
                'delete' => [true, true]
            ]);
            $dispatcher->dismiss(31);
            $first = is_file($output) ? json_decode(file_get_contents($output), true, 512, JSON_THROW_ON_ERROR) : null;
            $dispatcher->dismiss(32);
            $second = is_file($output) ? json_decode(file_get_contents($output), true, 512, JSON_THROW_ON_ERROR) : null;

            return [$first, $second, array_values(array_filter($orm->calls, fn($call) => $call[0] === 'delete'))];
        }),
        'assert'      => fn($result) => $result === [
            ['label' => 'first'], ['label' => 'second', 'fail' => true],
            [['delete', Message::class, 31, true], ['delete', Message::class, 32, true]]
        ]
    ]
];
