<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2025
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\orm\Entity;

[$params, $providers] = eQual::announce([
    'description'   => "Update the getActions() return function of an entity",
    'help'          => "This controller relies on the PHP binary. Ensure the PHP binary is present in the PATH.",
    'params'        => [
        'entity' => [
            'type'          => 'string',
            'description'   => 'Name of the entity (class).',
            'required'      => true
        ],
        'payload' => [
            'type'          => 'array',
            'description'   => 'Actions definition.',
            'required'      => true
        ]
    ],
    'access'        => [
        'visibility'    => 'protected',
        'groups'        => ['admins']
    ],
    'response'      => [
        'content-type'  => 'text/plain',
        'charset'       => 'UTF-8',
        'accept-origin' => '*'
    ],
    'providers'     => ['context', 'orm']
]);

/**
 * @var \equal\php\Context          $context
 * @var \equal\orm\ObjectManager    $orm
 */
['context' => $context, 'orm' => $orm] = $providers;

$entity = new Entity($params['entity']);

// force class autoload
$model = $orm->getModel($params['entity']);
if(!$model) {
    throw new Exception("unknown_entity", EQ_ERROR_INVALID_PARAM);
}

$method_name = 'getActions' ;
$class = new ReflectionClass($model::getType());

if(!$class->hasMethod($method_name) || $class->getMethod($method_name)->class !== $model::getType()) {
    eQual::run('do','core_config_create-actions',['entity' => $entity->getFullName()], true);
}

$entity->updateMethod($method_name, $params['payload']);

$context
    ->httpResponse()
    ->status(204)
    ->send();
