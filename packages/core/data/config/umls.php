<?php
/*
    This file is part of the eQual framework <http://www.github.com/cedricfrancoys/equal>
    Some Rights Reserved, Cedric Francoys, 2010-2024
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

[$params, $providers] = eQual::announce([
    'description'   => 'Returns the list of UML files defined in a given package.',
    'params'        => [
        'type' => [
            'type'          => 'string',
            'description'   => 'Type of the UML data',
            'selection'     => ['erd']
        ],
        'package' => [
            'type'          => 'string',
            'description'   => 'The specific package to retrieve UML files from',
            'required'      => true
        ]
    ],
    'response'      => [
        'content-type'  => 'application/json',
        'charset'       => 'UTF-8',
        'accept-origin' => '*'
    ],
    'providers'     => ['context']
]);

/**
 * @var \equal\php\Context $context
 */
['context' => $context] = $providers;

$hasSubItems = function($directory, $extension) use(&$hasSubItems) {
    $files = glob($directory . '/*.' . $extension);
    if(count($files)) {
        return true;
    }
    foreach (glob($directory . '/*', GLOB_ONLYDIR | GLOB_NOSORT) as $node) {
        if($hasSubItems($node, $extension)) {
            return true;
        }
    }
    return false;
};

$endsWith = function($haystack, $needle) {
    $length = strlen($needle);
    return !$length || substr($haystack, -$length) === $needle;
};

/**
 * #memo - this method highly differs from the one in controllers.php , translations.php and menu.php
 */
$recurseDir = function($directory, $extension, $type, $parent_name = '') use($hasSubItems, $endsWith, &$recurseDir) {
    $result = [];
    if (is_dir($directory)) {
        $list = glob($directory . '/*');
        foreach ($list as $node) {
            $filename = basename($node, '.' . $extension);
            if (is_dir($node)) {
                if (!$hasSubItems($node, $extension)) {
                    continue;
                }
                $result = array_merge($result, $recurseDir($node, $extension, $type, $parent_name . '/' . $filename));
            } elseif (pathinfo($node, PATHINFO_EXTENSION) == $extension && $endsWith($filename, $type)) {
                $entity = (strlen($parent_name) ? $parent_name . '/' : '') . $filename . '.' . $extension;
                $result[] = $entity;
            }
        }
    }
    return $result;
};

$package = $params['package'];
$umlPath = EQ_BASEDIR . "/packages/{$package}/uml";

$result = $recurseDir($umlPath, "json", $params['type']);

$context
    ->httpResponse()
    ->body(json_encode([$package => $result]))
    ->send();
