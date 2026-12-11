<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\organic;

use equal\orm\Model;
use equal\services\Container;

class Service extends Singleton {
    /*  All services are instantiated through the service container
        which instance is, in turn, made available as public member
    */
    protected $container;

    /**
     * Returns a list of constant names that the service expects to be available.
     *
     * @return array
     */
    public static function constants() { return []; }

    /**
     * Returns the service identifiers that the service may resolve on demand.
     *
     * @return string[]
     */
    public static function getServiceDependencies(): array {
        return [];
    }

    /**
     * Resolves a declared service dependency on demand.
     */
    protected function inject(string $name) {
        if(!in_array($name, static::getServiceDependencies(), true)) {
            trigger_error("PHP::Unknown service dependency '{$name}' requested by service " . static::class . '.', EQ_REPORT_ERROR);
            throw new \Exception('unknown_service_dependency', EQ_ERROR_INVALID_CONFIG);
        }

        return $this->container->get($name);
    }

    /**
     * Returns the persistent model classes required by the service.
     *
     * @return array<string, class-string<Model>>
     */
    public static function getModelDependencies(): array {
        return [];
    }

    /**
     * Resolves a persistent model dependency by its service-local name.
     *
     * @return class-string<Model>
     */
    protected function resolveModelDependency(string $name): string {
        $dependencies = static::getModelDependencies();

        if(!isset($dependencies[$name]) || !is_string($dependencies[$name])) {
            trigger_error("PHP::Unknown model dependency '{$name}' requested by service " . static::class . '.', EQ_REPORT_ERROR);
            throw new \Exception('unknown_model_dependency', EQ_ERROR_INVALID_CONFIG);
        }

        $model = $dependencies[$name];

        try {
            $is_model = is_a($model, Model::class, true);
        }
        catch(\Throwable $e) {
            trigger_error("PHP::Unable to load model dependency '{$name}' ({$model}) requested by service " . static::class . ': ' . $e->getMessage(), EQ_REPORT_ERROR);
            throw new \Exception('invalid_model_dependency', EQ_ERROR_INVALID_CONFIG, $e);
        }

        if(!$is_model) {
            trigger_error("PHP::Invalid model dependency '{$name}' ({$model}) requested by service " . static::class . '.', EQ_REPORT_ERROR);
            throw new \Exception('invalid_model_dependency', EQ_ERROR_INVALID_CONFIG);
        }

        return $model;
    }


    public function getContainer() {
        return $this->container;
    }

    public function setContainer(&$container) {
        $this->container = $container;
    }

}
