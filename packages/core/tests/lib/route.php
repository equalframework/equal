<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\route\Router;

$withRouteFiles = function(array $files, callable $run) {
    $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'equal-route-'.bin2hex(random_bytes(8));
    if(!mkdir($directory, 0700)) {
        throw new RuntimeException('Unable to create the routing test directory.');
    }

    try {
        foreach($files as $name => $contents) {
            if(file_put_contents($directory.'/'.$name, $contents) === false) {
                throw new RuntimeException('Unable to write the routing test fixture.');
            }
        }
        return $run($directory);
    }
    finally {
        foreach(array_keys($files) as $name) {
            $path = $directory.'/'.$name;
            if(is_file($path)) {
                unlink($path);
            }
        }
        rmdir($directory);
    }
};

$tests = [
    '1001' => [
        'description' => 'Normalize a controller operation and decode its query parameters.',
        'act'         => fn() => Router::normalizeOperation('/index.php?lang=fr&GET=demo_list&label=A%26B&ids%5B%5D=12&ids%5B%5D=34'),
        'assert'      => fn($operation) => $operation === [
            'name' => 'demo_list',
            'type' => 'get',
            'params' => ['lang' => 'fr', 'label' => 'A&B', 'ids' => ['12', '34']]
        ]
    ],
    '1002' => [
        'description' => 'Return an empty operation when the query contains no supported operation.',
        'act'         => fn() => Router::normalizeOperation('?page=2&locale=fr'),
        'assert'      => fn($operation) => $operation === []
    ],
    '1003' => [
        'description' => 'Normalize a shorthand route as a GET route.',
        'act'         => fn() => (new Router())->normalize('/catalog/items', '?get=demo_items'),
        'assert'      => fn($routes) => $routes === [[
            'method' => 'GET',
            'path' => '/catalog/items',
            'parts' => ['catalog', 'items'],
            'operation' => ['name' => 'demo_items', 'type' => 'get', 'params' => []]
        ]]
    ],
    '1004' => [
        'description' => 'Normalize an operation and a redirect declared for different methods.',
        'act'         => fn() => (new Router())->normalize('/catalog', [
            'GET' => ['operation' => '/catalog/items'],
            'POST' => ['operation' => '?do=demo_create&format=json', 'description' => 'Create an item']
        ]),
        'assert'      => fn($routes) => $routes === [
            ['method' => 'GET', 'path' => '/catalog', 'parts' => ['catalog'], 'redirect' => '/catalog/items'],
            [
                'method' => 'POST',
                'path' => '/catalog',
                'parts' => ['catalog'],
                'operation' => ['name' => 'demo_create', 'type' => 'do', 'params' => ['format' => 'json']],
                'description' => 'Create an item'
            ]
        ]
    ],
    '2001' => [
        'description' => 'Resolve a static route using GET by default.',
        'arrange'     => fn() => (new Router())->add(['/catalog' => '?show=demo_catalog']),
        'act'         => fn($router) => $router->resolve('/catalog'),
        'assert'      => fn($route) => $route === [
            'method' => 'GET',
            'path' => '/catalog',
            'parts' => ['catalog'],
            'operation' => ['name' => 'demo_catalog', 'type' => 'show', 'params' => []],
            'params' => []
        ]
    ],
    '2002' => [
        'description' => 'Resolve the controller and description for the requested HTTP method.',
        'arrange'     => fn() => (new Router())->add([
            '/catalog' => [
                'GET' => ['operation' => '?get=demo_items'],
                'POST' => ['operation' => '?do=demo_create', 'description' => 'Create an item']
            ]
        ]),
        'act'         => fn($router) => [$router->resolve('/catalog', 'POST'), $router->resolve('/catalog', 'DELETE')],
        'assert'      => fn($routes) => $routes === [[
            'method' => 'POST',
            'path' => '/catalog',
            'parts' => ['catalog'],
            'operation' => ['name' => 'demo_create', 'type' => 'do', 'params' => []],
            'description' => 'Create an item',
            'params' => []
        ], null]
    ],
    '2003' => [
        'description' => 'Keep captured path parameters separate from operation query parameters.',
        'arrange'     => fn() => (new Router())->add(['/catalog/:id' => '?get=demo_item&id=default&format=short']),
        'act'         => fn($router) => $router->resolve('/catalog/42'),
        'assert'      => fn($route) => $route === [
            'method' => 'GET',
            'path' => '/catalog/:id',
            'parts' => ['catalog', ':id'],
            'operation' => ['name' => 'demo_item', 'type' => 'get', 'params' => ['id' => 'default', 'format' => 'short']],
            'params' => ['id' => '42']
        ]
    ],
    '2004' => [
        'description' => 'Capture an optional path parameter only when the request provides it.',
        'arrange'     => fn() => (new Router())->add(['/archive/:year/:month?' => '?get=demo_archive']),
        'act'         => fn($router) => [$router->resolve('/archive/2026'), $router->resolve('/archive/2026/03')],
        'assert'      => fn($routes) => ($routes[0]['params'] ?? null) === ['year' => '2026']
            && ($routes[1]['params'] ?? null) === ['year' => '2026', 'month' => '03']
    ],
    '2005' => [
        'description' => 'Reject paths with mismatched literals or the wrong number of segments.',
        'arrange'     => fn() => (new Router())->add(['/catalog/:id/detail' => '?get=demo_item']),
        'act'         => fn($router) => [
            $router->resolve('/catalog'),
            $router->resolve('/catalog/42'),
            $router->resolve('/catalog/42/summary'),
            $router->resolve('/catalog/42/detail/extra')
        ],
        'assert'      => fn($routes) => $routes === [null, null, null, null]
    ],
    '2006' => [
        'description' => 'Return the redirect template and captured parameters for a matching route.',
        'arrange'     => fn() => (new Router())->add(['/old/:id' => '/catalog/:id']),
        'act'         => fn($router) => $router->resolve('/old/42'),
        'assert'      => fn($route) => $route === [
            'method' => 'GET',
            'path' => '/old/:id',
            'parts' => ['old', ':id'],
            'params' => ['id' => '42'],
            'redirect' => '/catalog/:id'
        ]
    ],
    '2007' => [
        'description' => 'Resolve the first matching route in provider and declaration order.',
        'arrange'     => fn() => (new Router())
            ->add(['/items/:id' => '?get=demo_first', '/items/special' => '?get=demo_second'])
            ->add(['/items/special' => '?get=demo_third', '/other' => '?get=demo_other']),
        'act'         => fn($router) => [$router->resolve('/items/special'), $router->resolve('/other')],
        'assert'      => fn($routes) => ($routes[0]['operation']['name'] ?? null) === 'demo_first'
            && ($routes[1]['operation']['name'] ?? null) === 'demo_other'
    ],
    '3001' => [
        'description' => 'List routes from all providers and keep the first declaration of a duplicate path.',
        'arrange'     => fn() => (new Router())
            ->add(['/shared' => '?get=demo_first', '/first' => '?get=demo_items'])
            ->add(['/shared' => '?get=demo_second', '/second' => '?show=demo_page']),
        'act'         => fn($router) => $router->getRoutes(),
        'assert'      => fn($routes) => count($routes) === 3
            && ($routes['/shared'] ?? null) === '?get=demo_first'
            && ($routes['/first'] ?? null) === '?get=demo_items'
            && ($routes['/second'] ?? null) === '?show=demo_page'
    ],
    '3002' => [
        'description' => 'Load route definitions from a JSON file.',
        'act'         => fn() => $withRouteFiles(['routes.json' => '{"/file":"?get=demo_file"}'], function($directory) {
            return (new Router())->add($directory.'/routes.json')->getRoutes();
        }),
        'assert'      => fn($routes) => $routes === ['/file' => '?get=demo_file']
    ],
    '3003' => [
        'description' => 'Continue through JSON files matched by a glob until a route is found.',
        'act'         => fn() => $withRouteFiles([
            '01-routes.json' => '{"/first":"?get=demo_first"}',
            '02-routes.json' => '{"/second/:id":"?get=demo_second"}'
        ], function($directory) {
            return (new Router())->add($directory.'/*.json')->resolve('/second/17');
        }),
        'assert'      => fn($route) => ($route['operation']['name'] ?? null) === 'demo_second'
            && ($route['params'] ?? null) === ['id' => '17']
    ],
    '3004' => [
        'description' => 'Continue to the next provider when a JSON glob has no matches.',
        'act'         => fn() => $withRouteFiles([], function($directory) {
            return (new Router())->add($directory.'/*.json')->add(['/fallback' => '?get=demo_fallback'])->resolve('/fallback');
        }),
        'assert'      => fn($route) => ($route['operation']['name'] ?? null) === 'demo_fallback'
    ],
    '3005' => [
        'description' => 'Report malformed JSON as a routing configuration error.',
        'act'         => fn() => $withRouteFiles(['invalid.json' => '{"unfinished":'], function($directory) {
            try {
                return (new Router())->add($directory.'/invalid.json')->getRoutes();
            }
            catch(Exception $exception) {
                return [$exception->getCode(), $exception->getMessage()];
            }
        }),
        'assert'      => fn($error) => $error === [EQ_ERROR_INVALID_CONFIG, 'malformed json in routing config file invalid.json']
    ]
];
