<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

[$params, $providers] = eQual::announce([
    'description'   => "Recursively retrieves the full map of translation values relating to a specified entity.",
    'params'        => [
        'entity' => [
            'type'          => 'string',
            'description'   => 'Full name (including namespace) of the class to look for (e.g. \'core\\User\').',
            'required'      => true
        ],
        'lang' => [
            'type'          => 'string',
            'description'   => 'Language for which values are requested (iso639 code expected).',
            'default'       => constant('DEFAULT_LANG')
        ]
    ],
    'response'      => [
        'content-type'  => 'application/json',
        'charset'       => 'utf-8',
        'accept-origin' => '*'
    ],
    'constants'     => ['DEFAULT_LANG'],
    'providers'     => ['context']
]);

/**
 * @var \equal\php\Context $context
 */
['context' => $context] = $providers;

$entity = $params['entity'];
$parents = [];

// for non-controller entities, retrieve parents hierarchy
$parts = explode('\\', $params['entity']);
$file = array_pop($parts);
if(!ctype_lower(substr($file, 0, 1))) {
    while(true) {
        $parent = get_parent_class($entity);
        if(!$parent) break;
        if($parent == 'equal\orm\Model') {
            // simulate Model class to be part of core package (to fallback to related translation files)
            $parents[] = 'core\Model';
        }
        else {
            $parents[] = $parent;
        }
        $entity = $parent;
    }
}

$parents[] = $params['entity'];

// init resulting lang schema
$result = [];

foreach($parents as $entity) {
    $parts = explode('\\', $entity);
    $package = array_shift($parts);

    $class_dir = implode('/', $parts);

    $files = [EQ_BASEDIR."/packages/$package/i18n/{$params['lang']}/$class_dir.json"];
    if(strpos($params['lang'], '_') !== false) {
        // fallback on language only
        $language = explode('_', $params['lang'])[0];
        array_unshift($files, EQ_BASEDIR."/packages/$package/i18n/$language/$class_dir.json");
    }

    foreach($files as $file) {
        if(!file_exists($file)) {
            continue;
        }

        if(($schema = json_decode(@file_get_contents($file), true)) === null) {
            throw new Exception("malformed_json", EQ_ERROR_INVALID_CONFIG);
        }

        if(empty($result)) {
            $result = $schema;
        }
        else {
            $result = array_replace_recursive($result, $schema);
        }
    }
}

// fallback on default view translations for nested translatable elements
if(isset($result['view']) && is_array($result['view'])) {
    foreach($result['view'] as $view_id => &$view_translation) {
        $parts = explode('.', $view_id, 2);
        if(count($parts) !== 2 || $parts[1] === 'default' || !is_array($view_translation)) {
            continue;
        }

        $default_view_id = $parts[0].'.default';
        if(!isset($result['view'][$default_view_id]) || !is_array($result['view'][$default_view_id])) {
            continue;
        }

        foreach($result['view'][$default_view_id] as $property => $default_translation) {
            if(!is_array($default_translation) || $default_translation === []) {
                continue;
            }
            if(!isset($view_translation[$property]) || $view_translation[$property] === []) {
                $view_translation[$property] = $default_translation;
            }
            elseif(is_array($view_translation[$property])) {
                $view_translation[$property] = array_replace_recursive($default_translation, $view_translation[$property]);
            }
        }
    }
    unset($view_translation);
}

$context
    ->httpResponse()
    ->body($result)
    ->send();
