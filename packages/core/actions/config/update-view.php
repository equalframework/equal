<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

[$params, $providers] = eQual::announce([
    'description'   => "save a representation of a view to a json file",
    'params'        => [
        'entity' => [
            'type'          => 'string',
            'description'   => 'Name of the entity.',
            'required'      => true
        ],
        'view_id' => [
            'type'          => 'string',
            'description'   => 'Identifier of the view.',
            'required'      => true
        ],
        'payload' => [
            'type'          => 'text',
            'description'   => 'View definition (JSON).',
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
    'providers'     => ['context']
]);

/**
 * @var \equal\php\Context $context
 */
['context' => $context] = $providers;

$entity = $params['entity'];
$view_id = $params['view_id'];

// Entity names are namespace identifiers, not filesystem paths.
if(!preg_match('/\A[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)+\z/', $entity)) {
    throw new Exception('invalid_entity', EQ_ERROR_INVALID_PARAM);
}

$schema_ids = [
    'form'      => 'urn:equal:json-schema:core:view.form',
    'list'      => 'urn:equal:json-schema:core:view.list',
    'search'    => 'urn:equal:json-schema:core:view.search',
    'chart'     => 'urn:equal:json-schema:core:view.chart',
    'dashboard' => 'urn:equal:json-schema:core:view.dashboard'
];

if(!preg_match('/\A(form|list|search|chart|dashboard)\.([A-Za-z_][A-Za-z0-9_-]*)\z/', $view_id, $matches)) {
    throw new Exception('invalid_view_id', EQ_ERROR_INVALID_PARAM);
}

$view_type = $matches[1];
$parts = explode('\\', $entity);
$package = array_shift($parts);
$entity_name = array_pop($parts);

$package_dir = realpath(EQ_BASEDIR . "/packages/{$package}");
if($package_dir === false || !is_dir($package_dir)) {
    throw new Exception('missing_package_dir', EQ_ERROR_INVALID_CONFIG);
}

$views_dir = realpath($package_dir . '/views');
if($views_dir === false || !is_dir($views_dir)) {
    throw new Exception('missing_views_dir', EQ_ERROR_INVALID_CONFIG);
}

$entity_dir = $views_dir;
foreach($parts as $part) {
    $entity_dir .= DIRECTORY_SEPARATOR . $part;
    if(is_link($entity_dir)) {
        throw new Exception('invalid_view_file', EQ_ERROR_INVALID_CONFIG);
    }
}

$candidate = $entity_dir . DIRECTORY_SEPARATOR . "{$entity_name}.{$view_id}.json";

if(is_link($candidate)) {
    throw new Exception('invalid_view_file', EQ_ERROR_INVALID_CONFIG);
}

$file = realpath($candidate);
if($file === false) {
    throw new Exception('missing_view_file', EQ_ERROR_UNKNOWN);
}

$views_prefix = rtrim(str_replace('\\', '/', $views_dir), '/') . '/';
$file_path = str_replace('\\', '/', $file);
$is_inside_views = PHP_OS_FAMILY === 'Windows'
    ? strncasecmp($file_path, $views_prefix, strlen($views_prefix)) === 0
    : strncmp($file_path, $views_prefix, strlen($views_prefix)) === 0;

if(!$is_inside_views) {
    throw new Exception('invalid_view_path', EQ_ERROR_INVALID_CONFIG);
}

if(!is_file($file)) {
    throw new Exception('invalid_view_file', EQ_ERROR_INVALID_CONFIG);
}

try {
    $payload_decoded = json_decode($params['payload'], false, 512, JSON_THROW_ON_ERROR);
}
catch(JsonException $e) {
    throw new Exception('malformed_view_schema', EQ_ERROR_INVALID_CONFIG);
}

$validation = eQual::run('get', 'core_json-validate', [
    'json'      => $params['payload'],
    'schema_id' => $schema_ids[$view_type]
]);

if(!($validation['result'] ?? false)) {
    throw new Exception('invalid_view_schema', EQ_ERROR_INVALID_CONFIG);
}

try {
    $json = json_encode(
        $payload_decoded,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    );
}
catch(JsonException $e) {
    throw new Exception('view_encoding_failed', EQ_ERROR_INVALID_CONFIG);
}

$result = file_put_contents($file, $json, LOCK_EX);

if($result === false) {
    throw new Exception('file_update_denied', EQ_ERROR_INVALID_CONFIG);
}

$context
    ->httpResponse()
    ->status(204)
    ->send();
