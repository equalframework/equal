<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\organic\Service;
use equal\organic\Singleton;
use equal\orm\Model;
use equal\services\Container;

class OrganicTestSingleton extends Singleton {
    protected function __construct(public readonly string $name) {}

    public static function isStaticCall(): bool {
        return self::_isStatic();
    }

    public function isInstanceCall(): bool {
        return !self::_isStatic();
    }
}

class OrganicTestChildSingleton extends OrganicTestSingleton {
}

class OrganicTestModel extends Model {
}

class OrganicTestService extends Service {
    public function __construct(Container $container) {
        $this->setContainer($container);
    }

    public static function getServiceDependencies(): array {
        return ['organic_test_dependency'];
    }

    public static function getModelDependencies(): array {
        // @phpstan-ignore return.type (The test deliberately registers a non-model class.)
        return [
            'model'     => OrganicTestModel::class,
            'non_model' => stdClass::class
        ];
    }

    public function resolveService(string $name) {
        return $this->inject($name);
    }

    public function resolveModel(string $name): string {
        return $this->resolveModelDependency($name);
    }
}

$capture_dependency_error = function (callable $resolve): ?array {
    set_error_handler(static fn() => true, EQ_REPORT_ERROR);
    try {
        $resolve();
    }
    catch(Exception $exception) {
        return [$exception->getMessage(), $exception->getCode()];
    }
    finally {
        restore_error_handler();
    }

    return null;
};

$tests = [
    '1001' => [
        'description' => 'Singleton reuses the first instance and constructor arguments for each concrete class.',
        'assert'      => function () {
            $parent = OrganicTestSingleton::getInstance('parent');
            $child = OrganicTestChildSingleton::getInstance('child');

            return $parent === OrganicTestSingleton::getInstance('other parent')
                && $child === OrganicTestChildSingleton::getInstance('other child')
                && $parent !== $child
                && $parent->name === 'parent'
                && $child->name === 'child';
        }
    ],

    '1002' => [
        'description' => 'Singleton distinguishes static and instance calls.',
        'assert'      => fn() => OrganicTestSingleton::isStaticCall()
            && OrganicTestSingleton::getInstance('parent')->isInstanceCall()
    ],

    '1003' => [
        'description' => 'Service resolves a declared dependency from its container.',
        'assert'      => function () {
            $dependency = new stdClass();
            $container = (new Container())->set('organic_test_dependency', $dependency);
            $service = new OrganicTestService($container);

            return $service->getContainer() === $container
                && $service->resolveService('organic_test_dependency') === $dependency;
        }
    ],

    '1004' => [
        'description' => 'Service rejects an undeclared dependency even when the container can resolve it.',
        'act'         => function () use ($capture_dependency_error) {
            $container = (new Container())->set('organic_test_undeclared', new stdClass());
            $service = new OrganicTestService($container);

            return $capture_dependency_error(fn() => $service->resolveService('organic_test_undeclared'));
        },
        'assert'      => fn($error) => $error === ['unknown_service_dependency', EQ_ERROR_INVALID_CONFIG]
    ],

    '1005' => [
        'description' => 'Service resolves a model dependency and reports missing or invalid declarations.',
        'act'         => function () use ($capture_dependency_error) {
            $service = new OrganicTestService(new Container());

            return [
                $service->resolveModel('model'),
                $capture_dependency_error(fn() => $service->resolveModel('missing')),
                $capture_dependency_error(fn() => $service->resolveModel('non_model'))
            ];
        },
        'assert'      => fn($result) => $result === [
            OrganicTestModel::class,
            ['unknown_model_dependency', EQ_ERROR_INVALID_CONFIG],
            ['invalid_model_dependency', EQ_ERROR_INVALID_CONFIG]
        ]
    ]
];
