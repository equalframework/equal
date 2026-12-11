<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

namespace core\tests\fixtures {
    class CollectionCoverageRecord extends \equal\orm\Model {
        public static function getColumns() {
            return [
                'name' => ['type' => 'string'],
                'enabled' => ['type' => 'boolean'],
                'parent_id' => ['type' => 'many2one', 'foreign_object' => self::class],
                'children_ids' => ['type' => 'one2many', 'foreign_object' => self::class, 'foreign_field' => 'parent_id']
            ];
        }

        public static function getActions() {
            return ['rename' => ['function' => 'renameCollection']];
        }

        protected static function renameCollection($self, $ids, $values, $lang) {
            $self->set(['name' => $values['prefix'].'-'.implode('-', $ids).'-'.$lang]);
        }
    }
}

namespace {
    use core\Group;
    use core\tests\fixtures\CollectionCoverageRecord;
    use equal\orm\Collection;
    use equal\orm\Domain;
    use equal\orm\Model;
    use equal\services\Container;

    $collection_fixture = static function(string $class = CollectionCoverageRecord::class): array {
        $orm = new class {
            public array $records = [
                11 => ['id' => 11, 'name' => 'First', 'enabled' => true, 'state' => 'instance', 'deleted' => false],
                22 => ['id' => 22, 'name' => 'Deleted', 'state' => 'instance', 'deleted' => true],
                33 => ['id' => 33, 'name' => 'Last', 'state' => 'instance', 'deleted' => false]
            ];
            public array $updates = [];

            public function getModel(string $class): Model {
                return new $class();
            }

            public function filterExistingIdentifiers(string $class, array $ids): array {
                return array_intersect($ids, array_keys($this->records));
            }

            public function search($class, $domain, $sort, $start, $limit, $lang): array {
                return array_keys(array_filter($this->records, [new Domain($domain), 'evaluate']));
            }

            public function read($class, array $ids, array $fields): array {
                $records = array_intersect_key($this->records, array_flip($ids));
                return array_map(static fn($record) => array_intersect_key($record, array_flip($fields)), $records);
            }

            public function validate($class, $ids, $values, $check_unique, $check_required): array {
                return [];
            }

            public function update($class, $ids, $values, $lang): int {
                foreach($ids as $id) {
                    $this->records[$id] = array_replace($this->records[$id], $values);
                }
                $this->updates[] = [$ids, $values['state'], $values['modifier'], $lang];
                return count($ids);
            }
        };
        $access = new class {
            public bool $allow_manage = true;
            public array $grants = [];

            public function isAllowed($operation, $class, $fields, $ids): bool {
                return $operation !== EQ_R_MANAGE || $this->allow_manage;
            }

            public function hasRight($operation, $class): bool {
                return false;
            }

            public function getUserObjectIdsWithRight($user, $operation, $class): array {
                return [11, 33];
            }

            public function grantUsers($users, $operation, $class, $fields, $ids): void {
                $this->grants[] = [$users, $operation, $class, $fields, $ids];
            }

            public function isCompliant($policy, $class, $ids, $user): array {
                return $policy === 'deny' ? ['policy_denied' => $ids] : [];
            }

            public function canPerform($action, $class, $ids, $user, $values): array {
                return empty($values['prefix']) ? ['prefix_required' => true] : [];
            }
        };
        $auth = new class {
            public function userId(): int {
                return 7;
            }
        };
        $logger = new class {
            public function log(...$arguments): void {}
        };
        $container = (new Container())
            ->set('orm', $orm)
            ->set('access', $access)
            ->set('auth', $auth)
            ->set('adapt', Container::getInstance()->get('adapt'))
            ->set('log', $logger);

        return [new Collection($class, $container), $orm, $access];
    };

    $collection_error = static function(callable $operation): ?array {
        try {
            $operation();
        }
        catch(\Exception $e) {
            return [$e->getMessage(), $e->getCode()];
        }
        return null;
    };

    $tests = [
        '1001' => [
            'description' => 'Collection normalizes identifiers from scalars, arrays and models, filtering invalid and missing records.',
            'act' => static function() use($collection_fixture) {
                [$collection] = $collection_fixture();
                $model = new CollectionCoverageRecord(['id' => 22]);
                $collection->ids([33, ['id' => '11'], $model, null, false, '', [], 'invalid', 99]);
                $initial_ids = $collection->ids();
                [$copy] = $collection_fixture();
                return [$initial_ids, $copy->ids($collection)->ids(), $collection->id($model)->ids(), $collection->id(['id' => '11'])->ids()];
            },
            'assert' => static fn($result) => $result === [[33, 11, 22], [33, 11, 22], [22], [11]]
        ],
        '1002' => [
            'description' => 'Collection reports malformed identifiers and rejects copying IDs from another model class.',
            'act' => static function() use($collection_fixture, $collection_error) {
                [$collection] = $collection_fixture();
                [$other] = $collection_fixture(Group::class);
                return [
                    $collection_error(static fn() => $collection->id(['id' => []])),
                    $collection_error(static fn() => $collection->id(new \stdClass())),
                    $collection_error(static fn() => $collection->ids($other))
                ];
            },
            'assert' => static fn($errors) => $errors === [
                ['non_scalar_or_missing_id', EQ_ERROR_INVALID_PARAM],
                ['non_scalar_id', EQ_ERROR_INVALID_PARAM],
                ['collection_class_mismatch', EQ_ERROR_INVALID_PARAM]
            ]
        ],
        '1003' => [
            'description' => 'Collection preserves identifier order across iteration, limits and shifts.',
            'act' => static function() use($collection_fixture) {
                [$collection] = $collection_fixture();
                $collection->ids([33, 11, 22])->set(['name' => 'Shared']);
                $visited = [];
                $same_collection = $collection->each(static function(int $id, Model $object) use(&$visited) {
                    $visited[$id] = $object['name'];
                }) === $collection;
                $initial_count = count($collection);
                $collection->limit(2)->shift(1)->shift(0);
                $slice = [$collection->limit(), $collection->ids(), $collection->last(true)];
                $collection->shift(1);
                return [$collection->getClass(), $same_collection, $visited, $initial_count, $slice, $collection->last(), $collection->count()];
            },
            'assert' => static fn($result) => $result === [
                CollectionCoverageRecord::class, true, [33 => 'Shared', 11 => 'Shared', 22 => 'Shared'], 3,
                [2, [11], ['id' => 11, 'name' => 'Shared']], null, 0
            ]
        ],
        '1004' => [
            'description' => 'Collection exports nested models and collections as keyed maps or adapted lists.',
            'act' => static function() use($collection_fixture) {
                [$collection] = $collection_fixture();
                [$children] = $collection_fixture();
                $children->id(22)->set(['enabled' => 0]);
                $collection->id(11)->set([
                    'enabled' => 1,
                    'parent_id' => new CollectionCoverageRecord(['id' => 33, 'name' => 'Parent']),
                    'children_ids' => $children
                ])->adapt('json');
                return [$collection->get(), $collection->toArray(), $collection->first(true)];
            },
            'assert' => static function($result) {
                [$map, $list, $first] = $result;
                return array_keys($map) === [11] && $map[11]['enabled'] === true
                    && $map[11]['parent_id']['id'] === 33 && $map[11]['parent_id']['name'] === 'Parent'
                    && $map[11]['children_ids'] === [22 => ['id' => 22, 'enabled' => false]]
                    && $list[0]['children_ids'] === [['id' => 22, 'enabled' => false]]
                    && $first === $list[0];
            }
        ],
        '1005' => [
            'description' => 'Collection restricts searches to readable records and filters soft-deleted objects unless requested.',
            'act' => static function() use($collection_fixture, $collection_error) {
                [$collection] = $collection_fixture();
                $searched = $collection->search()->ids();
                $read = $collection->ids([11, 22])->read(['name', 'unknown'])->get();
                $explicit = $collection->ids([11, 22])->read(['name', 'deleted'])->get();
                return [
                    $searched, array_keys($read), $read[11]['name'], array_key_exists('unknown', $read[11]),
                    $explicit[22]['deleted'], $collection_error(static fn() => $collection->search([], ['invalid']))
                ];
            },
            'assert' => static fn($result) => $result === [[11, 33], [11], 'First', false, true, ['invalid_search_params', EQ_ERROR_INVALID_PARAM]]
        ],
        '1006' => [
            'description' => 'Collection archive and restore changes both the stored and in-memory state.',
            'act' => static function() use($collection_fixture) {
                [$collection, $orm] = $collection_fixture();
                $collection->ids([11, 33])->lang('fr')->archive();
                $archived = [$collection->first()['state'], $orm->records[33]['state']];
                $collection->restore();
                return [$archived, $collection->last()['state'], $orm->records[11]['state'], $orm->updates];
            },
            'assert' => static fn($result) => $result === [
                ['archive', 'archive'], 'instance', 'instance',
                [[[11, 33], 'archive', 7, 'fr'], [[11, 33], 'instance', 7, 'fr']]
            ]
        ],
        '1007' => [
            'description' => 'Collection checks manage access before granting user rights and propagates policy violations.',
            'act' => static function() use($collection_fixture, $collection_error) {
                [$collection, , $access] = $collection_fixture();
                $collection->id(11)->grant([7], EQ_R_READ, ['name']);
                $access->allow_manage = false;
                $denied = $collection_error(static fn() => $collection->grant([7], EQ_R_UPDATE));
                return [
                    $access->grants,
                    $denied,
                    $collection->assert('allow') === $collection,
                    $collection_error(static fn() => $collection->assertPolicies(['allow', 'deny']))
                ];
            },
            'assert' => static fn($result) => $result === [
                [[[7], EQ_R_READ, CollectionCoverageRecord::class, ['name'], [11]]],
                ['MANAGE,'.CollectionCoverageRecord::class, EQ_ERROR_NOT_ALLOWED],
                true,
                [serialize(['policy_denied' => [11]]), EQ_ERROR_INVALID_PARAM]
            ]
        ],
        '1008' => [
            'description' => 'Collection dispatches an allowed action and rejects denied or unknown actions.',
            'act' => static function() use($collection_fixture, $collection_error) {
                [$collection] = $collection_fixture();
                $collection->ids([11, 33])->lang('fr')->do('rename', ['prefix' => 'Record']);
                $denied = $collection_error(static fn() => $collection->do('rename'));
                $unknown = $collection_error(static fn() => $collection->do('unknown', ['prefix' => 'Record']));
                return [
                    $collection->first()['name'], $collection->last()['name'],
                    $denied,
                    $unknown,
                    $collection->ids([])->do('rename')->assertPolicies('deny')->ids()
                ];
            },
            'assert' => static fn($result) => $result === [
                'Record-11-33-fr', 'Record-11-33-fr',
                [serialize(['prefix_required' => true]), EQ_ERROR_INVALID_PARAM],
                [serialize(['invalid_action' => 'unknown_action']), EQ_ERROR_INVALID_PARAM],
                []
            ]
        ]
    ];
}
