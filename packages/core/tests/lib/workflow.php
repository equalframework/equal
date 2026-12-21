<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cedric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

namespace core\tests\fixtures\workflow {

    class WorkflowTransitionProbe extends \core\security\AuthenticationFactor
    {
        private static $transition_events = [];
        private static $fail_id = null;
        private static $cascade_id = null;
        private static $failure_code = 0;

        public static function configureFailure($fail_id = null, $cascade_id = null, $failure_code = 0) {
            self::$fail_id = $fail_id;
            self::$cascade_id = $cascade_id;
            self::$failure_code = $failure_code;
        }

        public static function getColumns(): array {
            return [
                'status' => [
                    'type'      => 'string',
                    'selection' => ['pending', 'active', 'blocked'],
                    'default'   => 'pending'
                ]
            ];
        }

        public static function getWorkflow(): array {
            return [
                'pending' => [
                    'transitions' => [
                        'activate' => [
                            'status'   => 'active',
                            'watch'    => ['confirmed_at'],
                            'onbefore' => 'onbeforeActivate',
                            'onafter'  => 'onafterActivate'
                        ],
                        'block' => [
                            'status'   => 'blocked',
                            'policies' => ['block_forbidden']
                        ]
                    ]
                ],
                'active' => [],
                'blocked' => []
            ];
        }

        public static function getPolicies(): array {
            return [
                'block_forbidden' => [
                    'function' => 'policyBlockForbidden'
                ]
            ];
        }

        public static function resetTransitionEvents() {
            self::$transition_events = [];
        }

        public static function getTransitionEvents() {
            return self::$transition_events;
        }

        protected static function policyBlockForbidden() {
            return ['block_forbidden'];
        }

        protected static function onbeforeActivate($self) {
            self::$transition_events[] = [
                'hook' => 'onbefore',
                'ids'  => $self->ids()
            ];
            $self->update(['label' => 'before']);
        }

        protected static function onafterActivate($self) {
            self::$transition_events[] = [
                'hook' => 'onafter',
                'ids'  => $self->ids()
            ];
            $self->update(['label' => 'after']);
            if(self::$cascade_id !== null && $self->ids()[0] !== self::$cascade_id) {
                self::id(self::$cascade_id)->transition('activate');
            }
            if($self->ids()[0] === self::$fail_id) {
                throw new \RuntimeException('workflow_test_failure', self::$failure_code);
            }
        }
    }
}

namespace {

    use core\tests\fixtures\workflow\WorkflowTransitionProbe;

    $tests = [
        '6101' => [
            'description' => 'Workflow: a valid transition succeeds in non-strict mode.',
            'act' => function() {
                WorkflowTransitionProbe::resetTransitionEvents();

                return WorkflowTransitionProbe::create([
                        'user_id' => EQ_ROOT_USER_ID,
                        'type'    => 'totp',
                        'label'   => 'pending'
                    ])
                    ->transition('activate')
                    ->read(['id', 'status', 'label'])
                    ->first();
            },
            'assert' => function($result) {
                $events = WorkflowTransitionProbe::getTransitionEvents();

                return ($result['status'] ?? null) === 'active'
                    && ($result['label'] ?? null) === 'after'
                    && array_column($events, 'hook') === ['onbefore', 'onafter'];
            },
            'rollback' => function($result) {
                $id = $result['id'] ?? 0;
                if($id > 0) {
                    WorkflowTransitionProbe::id($id)->delete(true);
                }
            }
        ],
        '6102' => [
            'description' => 'Workflow: a valid transition succeeds in strict mode.',
            'act' => function() {
                WorkflowTransitionProbe::resetTransitionEvents();

                return WorkflowTransitionProbe::create([
                        'user_id' => EQ_ROOT_USER_ID,
                        'type'    => 'totp',
                        'label'   => 'pending'
                    ])
                    ->transition('activate', true)
                    ->read(['id', 'status', 'label'])
                    ->first();
            },
            'assert' => function($result) {
                $events = WorkflowTransitionProbe::getTransitionEvents();

                return ($result['status'] ?? null) === 'active'
                    && ($result['label'] ?? null) === 'after'
                    && array_column($events, 'hook') === ['onbefore', 'onafter'];
            },
            'rollback' => function($result) {
                $id = $result['id'] ?? 0;
                if($id > 0) {
                    WorkflowTransitionProbe::id($id)->delete(true);
                }
            }
        ],
        '6103' => [
            'description' => 'Workflow: repeating a transition in non-strict mode is a side-effect-free no-op.',
            'arrange' => function() {
                $object = WorkflowTransitionProbe::create([
                        'user_id' => EQ_ROOT_USER_ID,
                        'type'    => 'totp',
                        'label'   => 'pending'
                    ])
                    ->transition('activate')
                    ->update(['label' => 'stable'])
                    ->read(['id'])
                    ->first();
                WorkflowTransitionProbe::resetTransitionEvents();

                return $object['id'];
            },
            'act' => function($id) {
                return WorkflowTransitionProbe::id($id)
                    ->transition('activate')
                    ->read(['id', 'status', 'label'])
                    ->first();
            },
            'assert' => function($result) {
                return ($result['status'] ?? null) === 'active'
                    && ($result['label'] ?? null) === 'stable'
                    && WorkflowTransitionProbe::getTransitionEvents() === [];
            },
            'rollback' => function($result) {
                $id = $result['id'] ?? 0;
                if($id > 0) {
                    WorkflowTransitionProbe::id($id)->delete(true);
                }
            }
        ],
        '6104' => [
            'description' => 'Workflow: repeating a transition in strict mode preserves the invalid-transition error.',
            'arrange' => function() {
                $object = WorkflowTransitionProbe::create([
                        'user_id' => EQ_ROOT_USER_ID,
                        'type'    => 'totp',
                        'label'   => 'pending'
                    ])
                    ->transition('activate')
                    ->update(['label' => 'stable'])
                    ->read(['id'])
                    ->first();
                WorkflowTransitionProbe::resetTransitionEvents();

                return $object['id'];
            },
            'act' => function($id) {
                $result = [
                    'id'      => $id,
                    'error'   => 0,
                    'details' => []
                ];
                try {
                    WorkflowTransitionProbe::id($id)->transition('activate', true);
                }
                catch(\Exception $e) {
                    $result['error'] = $e->getCode();
                    $details = @unserialize($e->getMessage());
                    $result['details'] = is_array($details) ? $details : [];
                }
                $result['object'] = WorkflowTransitionProbe::id($id)
                    ->read(['status', 'label'])
                    ->first();

                return $result;
            },
            'assert' => function($result) {
                return ($result['error'] ?? 0) === EQ_ERROR_INVALID_PARAM
                    && isset($result['details']['invalid_transition'])
                    && ($result['object']['status'] ?? null) === 'active'
                    && ($result['object']['label'] ?? null) === 'stable'
                    && WorkflowTransitionProbe::getTransitionEvents() === [];
            },
            'rollback' => function($result) {
                $id = $result['id'] ?? 0;
                if($id > 0) {
                    WorkflowTransitionProbe::id($id)->delete(true);
                }
            }
        ],
        '6105' => [
            'description' => 'Workflow: forbidden transitions keep their existing errors in both modes.',
            'act' => function() {
                $ids = [];
                $errors = [];
                foreach([false, true] as $strict) {
                    $object = WorkflowTransitionProbe::create([
                            'user_id' => EQ_ROOT_USER_ID,
                            'type'    => 'totp',
                            'label'   => 'pending'
                        ])
                        ->read(['id'])
                        ->first();
                    $ids[] = $object['id'];
                    try {
                        WorkflowTransitionProbe::id($object['id'])->transition('block', $strict);
                        $errors[] = [];
                    }
                    catch(\Exception $e) {
                        $details = @unserialize($e->getMessage());
                        $errors[] = is_array($details) ? $details : [];
                    }
                }

                return [
                    'ids'     => $ids,
                    'errors'  => $errors,
                    'objects' => WorkflowTransitionProbe::ids($ids)
                        ->read(['status'])
                        ->toArray()
                ];
            },
            'assert' => function($result) {
                return isset($result['errors'][0]['block_forbidden'])
                    && isset($result['errors'][1]['block_forbidden'])
                    && array_column($result['objects'], 'status') === ['pending', 'pending'];
            },
            'rollback' => function($result) {
                if(count($result['ids'] ?? [])) {
                    WorkflowTransitionProbe::ids($result['ids'])->delete(true);
                }
            }
        ],
        '6106' => [
            'description' => 'Workflow: a non-strict collection transition skips each object already at the target status.',
            'arrange' => function() {
                $pending = WorkflowTransitionProbe::create([
                        'user_id' => EQ_ROOT_USER_ID,
                        'type'    => 'totp',
                        'label'   => 'pending'
                    ])
                    ->read(['id'])
                    ->first();
                $active = WorkflowTransitionProbe::create([
                        'user_id' => EQ_ROOT_USER_ID,
                        'type'    => 'totp',
                        'label'   => 'pending'
                    ])
                    ->transition('activate')
                    ->update(['label' => 'stable'])
                    ->read(['id'])
                    ->first();
                WorkflowTransitionProbe::resetTransitionEvents();

                return [
                    'pending_id' => $pending['id'],
                    'active_id'  => $active['id']
                ];
            },
            'act' => function($ids) {
                WorkflowTransitionProbe::ids([$ids['pending_id'], $ids['active_id']])
                    ->transition('activate');

                return [
                    'ids'     => $ids,
                    'objects' => WorkflowTransitionProbe::ids([$ids['pending_id'], $ids['active_id']])
                        ->read(['id', 'status', 'label'])
                        ->toArray(),
                    'events'  => WorkflowTransitionProbe::getTransitionEvents()
                ];
            },
            'assert' => function($result) {
                $objects = [];
                foreach($result['objects'] as $object) {
                    $objects[$object['id']] = $object;
                }

                return ($objects[$result['ids']['pending_id']]['status'] ?? null) === 'active'
                    && ($objects[$result['ids']['pending_id']]['label'] ?? null) === 'after'
                    && ($objects[$result['ids']['active_id']]['status'] ?? null) === 'active'
                    && ($objects[$result['ids']['active_id']]['label'] ?? null) === 'stable'
                    && array_column($result['events'], 'hook') === ['onbefore', 'onafter']
                    && ($result['events'][0]['ids'] ?? []) === [$result['ids']['pending_id']]
                    && ($result['events'][1]['ids'] ?? []) === [$result['ids']['pending_id']];
            },
            'rollback' => function($result) {
                $ids = array_values($result['ids'] ?? []);
                if(count($ids)) {
                    WorkflowTransitionProbe::ids($ids)->delete(true);
                }
            }
        ],
        '6107' => [
            'description' => 'Workflow: a hook failure rolls back every object and clears cached values.',
            'act' => function() {
                $ids = [];
                foreach([1, 2] as $_) {
                    $ids[] = WorkflowTransitionProbe::create([
                        'user_id' => EQ_ROOT_USER_ID, 'type' => 'totp', 'label' => 'pending'
                    ])->read(['id'])->first()['id'];
                }
                WorkflowTransitionProbe::configureFailure($ids[1]);
                $error = 0;
                $message = null;
                $type = null;
                try {
                    WorkflowTransitionProbe::ids($ids)->transition('activate');
                }
                catch(\Exception $e) {
                    $error = $e->getCode();
                    $message = $e->getMessage();
                    $type = get_class($e);
                }
                finally {
                    WorkflowTransitionProbe::configureFailure();
                }
                return [
                    'ids' => $ids,
                    'error' => $error,
                    'message' => $message,
                    'type' => $type,
                    'objects' => WorkflowTransitionProbe::ids($ids)->read(['status', 'label'])->toArray()
                ];
            },
            'assert' => fn($result) => $result['error'] === 0
                && $result['message'] === 'workflow_test_failure'
                && $result['type'] === \RuntimeException::class
                && array_column($result['objects'], 'status') === ['pending', 'pending']
                && array_column($result['objects'], 'label') === ['pending', 'pending'],
            'rollback' => fn($result) => WorkflowTransitionProbe::ids($result['ids'])->delete(true)
        ],
        '6108' => [
            'description' => 'Workflow: a failed cascading transition rolls back the outer transition.',
            'act' => function() {
                $ids = [];
                foreach([1, 2] as $_) {
                    $ids[] = WorkflowTransitionProbe::create([
                        'user_id' => EQ_ROOT_USER_ID, 'type' => 'totp', 'label' => 'pending'
                    ])->read(['id'])->first()['id'];
                }
                WorkflowTransitionProbe::configureFailure($ids[1], $ids[1]);
                $error = 0;
                $message = null;
                $type = null;
                try {
                    WorkflowTransitionProbe::id($ids[0])->transition('activate');
                }
                catch(\Exception $e) {
                    $error = $e->getCode();
                    $message = $e->getMessage();
                    $type = get_class($e);
                }
                finally {
                    WorkflowTransitionProbe::configureFailure();
                }
                return [
                    'ids' => $ids,
                    'error' => $error,
                    'message' => $message,
                    'type' => $type,
                    'objects' => WorkflowTransitionProbe::ids($ids)->read(['status', 'label'])->toArray()
                ];
            },
            'assert' => fn($result) => $result['error'] === 0
                && $result['message'] === 'workflow_test_failure'
                && $result['type'] === \RuntimeException::class
                && array_column($result['objects'], 'status') === ['pending', 'pending']
                && array_column($result['objects'], 'label') === ['pending', 'pending'],
            'rollback' => fn($result) => WorkflowTransitionProbe::ids($result['ids'])->delete(true)
        ],
        '6109' => [
            'description' => 'Workflow: cascading transitions commit together.',
            'act' => function() {
                $ids = [];
                foreach([1, 2] as $_) {
                    $ids[] = WorkflowTransitionProbe::create([
                        'user_id' => EQ_ROOT_USER_ID, 'type' => 'totp', 'label' => 'pending'
                    ])->read(['id'])->first()['id'];
                }
                WorkflowTransitionProbe::configureFailure(null, $ids[1]);
                try {
                    WorkflowTransitionProbe::id($ids[0])->transition('activate');
                }
                finally {
                    WorkflowTransitionProbe::configureFailure();
                }
                return [
                    'ids' => $ids,
                    'objects' => WorkflowTransitionProbe::ids($ids)->read(['status', 'label'])->toArray()
                ];
            },
            'assert' => fn($result) => array_column($result['objects'], 'status') === ['active', 'active']
                && array_column($result['objects'], 'label') === ['after', 'after'],
            'rollback' => fn($result) => WorkflowTransitionProbe::ids($result['ids'])->delete(true)
        ],
        '6110' => [
            'description' => 'Workflow: an automatic transition failure is raised by Collection::update().',
            'act' => function() {
                $id = WorkflowTransitionProbe::create([
                    'user_id' => EQ_ROOT_USER_ID, 'type' => 'totp', 'label' => 'pending'
                ])->read(['id'])->first()['id'];
                WorkflowTransitionProbe::configureFailure($id);
                $error = null;
                try {
                    WorkflowTransitionProbe::id($id)->update(['confirmed_at' => time()]);
                }
                catch(\Exception $e) {
                    $error = [get_class($e), $e->getMessage(), $e->getCode()];
                }
                finally {
                    WorkflowTransitionProbe::configureFailure();
                }
                return [
                    'id' => $id,
                    'error' => $error,
                    'object' => WorkflowTransitionProbe::id($id)->read(['status', 'label'])->first()
                ];
            },
            'assert' => fn($result) => $result['error'] === [\Exception::class, 'update_failed', EQ_ERROR_UNKNOWN]
                && $result['object']['status'] === 'pending'
                && $result['object']['label'] === 'pending',
            'rollback' => fn($result) => WorkflowTransitionProbe::id($result['id'])->delete(true)
        ],
        '6111' => [
            'description' => 'Workflow: automatic transition errors normalize positive codes and preserve negative codes.',
            'act' => function() {
                $ids = [];
                $errors = [];
                foreach([42, EQ_ERROR_SQL] as $code) {
                    $id = WorkflowTransitionProbe::create([
                        'user_id' => EQ_ROOT_USER_ID, 'type' => 'totp', 'label' => 'pending'
                    ])->read(['id'])->first()['id'];
                    $ids[] = $id;
                    WorkflowTransitionProbe::configureFailure($id, null, $code);
                    try {
                        WorkflowTransitionProbe::id($id)->update(['confirmed_at' => time()]);
                    }
                    catch(\Exception $e) {
                        $errors[] = $e->getCode();
                    }
                    finally {
                        WorkflowTransitionProbe::configureFailure();
                    }
                }
                return [
                    'ids' => $ids,
                    'errors' => $errors,
                    'objects' => WorkflowTransitionProbe::ids($ids)->read(['status', 'label'])->toArray()
                ];
            },
            'assert' => fn($result) => $result['errors'] === [EQ_ERROR_UNKNOWN, EQ_ERROR_SQL]
                && array_column($result['objects'], 'status') === ['pending', 'pending']
                && array_column($result['objects'], 'label') === ['pending', 'pending'],
            'rollback' => fn($result) => WorkflowTransitionProbe::ids($result['ids'])->delete(true)
        ]
    ];
}
