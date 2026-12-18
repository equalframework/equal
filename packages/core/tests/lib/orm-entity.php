<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use core\Group;
use equal\orm\Entity;
use equal\orm\Model;

$rewrite_entity_fixture = static function(callable $edit, string $method = 'columns'): array {
    $directory = sys_get_temp_dir().'/equal-entity-'.bin2hex(random_bytes(8));
    if(!mkdir($directory, 0700)) {
        throw new RuntimeException('Unable to create the Entity test fixture directory.');
    }

    $namespace = 'EqualEntityFixture'.bin2hex(random_bytes(8));
    $original = $directory.'/original.php';
    $updated = $directory.'/updated.php';
    try {
        $source = <<<'PHP'
            <?php
            namespace FIXTURE_NAMESPACE;
            class Record {
                public static function columns() {
                    return ['keep' => ['type' => 'string']];
                }

                public static function legacy() {
                    return 'legacy value';
                }

                public static function sibling() {
                    return 'untouched';
                }
            }
            PHP;
        file_put_contents($original, str_replace('FIXTURE_NAMESPACE', $namespace, $source));
        require $original;
        $edit(new Entity($namespace.'\Record'));

        // Load the rewritten source under a fresh class name so PHP reads the new method body.
        file_put_contents($updated, str_replace($namespace, $namespace.'Updated', file_get_contents($original)));
        require $updated;
        $class = $namespace.'Updated\Record';
        return [$class::$method(), $class::sibling()];
    }
    finally {
        foreach([$original, $updated] as $path) {
            if(is_file($path)) {
                unlink($path);
            }
        }
        rmdir($directory);
    }
};

$tests = [
    '1001' => [
        'description' => 'Entity resolves model and controller names, source paths and parent classes.',
        'act' => static function() {
            $model = new Entity(Group::class);
            $controller = new Entity('_core_model_chart_');
            $hypothetical = new Entity('fixture\catalog\Item');
            return [
                $model->getType(), $model->getName(), $model->getFullFilePath(), $model->getParent()?->getFullName(),
                $controller->getType(), $controller->getPackageName(), $controller->getNamespace(),
                $controller->getFullFilePath(), $controller->getParent(), $hypothetical->getParent()?->getFullName()
            ];
        },
        'assert' => static fn($result) => $result === [
            'class', 'Group', EQ_BASEDIR.'/packages/core/classes/Group.class.php', Model::class,
            'controller', 'core', 'core\model', EQ_BASEDIR.'/packages/core/data/model/chart.php', null, 'catalog\Item'
        ]
    ],
    '1002' => [
        'description' => 'Entity replaces a method with nested data or an empty array while preserving sibling methods.',
        'act' => static function() use($rewrite_entity_fixture) {
            $data = ['quantity' => ['type' => 'integer', 'default' => 0, 'selection' => ['one', 'two']]];
            return [
                $rewrite_entity_fixture(static fn($entity) => $entity->updateMethod('columns', $data)),
                $rewrite_entity_fixture(static fn($entity) => $entity->updateMethod('columns', []))
            ];
        },
        'assert' => static fn($results) => $results === [
            [['quantity' => ['type' => 'integer', 'default' => 0, 'selection' => ['one', 'two']]], 'untouched'],
            [[], 'untouched']
        ]
    ],
    '1003' => [
        'description' => 'Entity adds missing keys, preserves an existing key and initializes a method that returned a scalar.',
        'act' => static fn() => [
            $rewrite_entity_fixture(static fn($entity) => $entity->updateMethodLine('columns', 'added', ['type' => 'boolean'])),
            $rewrite_entity_fixture(static fn($entity) => $entity->updateMethodLine('columns', 'keep', ['type' => 'boolean'])),
            $rewrite_entity_fixture(static fn($entity) => $entity->updateMethodLine('legacy', 'added', true), 'legacy')
        ],
        'assert' => static fn($results) => $results === [
            [['keep' => ['type' => 'string'], 'added' => ['type' => 'boolean']], 'untouched'],
            [['keep' => ['type' => 'string']], 'untouched'],
            [['added' => true], 'untouched']
        ]
    ],
    '1004' => [
        'description' => 'Entity rejects updates for missing methods and reports unknown classes.',
        'act' => static function() use($rewrite_entity_fixture) {
            $results = [];
            foreach([
                static fn() => $rewrite_entity_fixture(static fn($entity) => $entity->updateMethod('missing', [])),
                static fn() => $rewrite_entity_fixture(static fn($entity) => $entity->updateMethodLine('missing', 'name')),
                static fn() => (new Entity('EqualMissingEntityFixture\Record'))->updateMethod('columns', []),
                static fn() => (new Entity('EqualMissingEntityFixture\Record'))->updateMethodLine('columns', 'name')
            ] as $edit) {
                try {
                    $edit();
                    $results[] = null;
                }
                catch(Exception $e) {
                    $results[] = [$e->getCode(), explode(':', $e->getMessage(), 2)[0]];
                }
            }
            return $results;
        },
        'assert' => static fn($results) => $results === [
            [EQ_ERROR_UNKNOWN, 'missing_method'], [EQ_ERROR_UNKNOWN, 'missing_method'],
            [EQ_ERROR_UNKNOWN, 'reflection_error'], [EQ_ERROR_UNKNOWN, 'reflection_error']
        ]
    ]
];
