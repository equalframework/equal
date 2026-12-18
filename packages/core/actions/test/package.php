<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\test\Tester;

[$params, $providers] = eQual::announce([
    'description'   => 'Check presence of test units for given package and run them, if any.',
    'params'        => [
        'package' => [
            'type'          => 'string',
            'usage'         => 'orm/package',
            'description'   => "Name of the package on which to perform test units",
            'default'       => '*'
        ],
        'scope' => [
            'type'          => 'string',
            'description'   => "Test directory under tests/. Use '*' for all recursive tests or 'directory/*' for a subtree. Defaults to top-level tests.",
            'default'       => null
        ],
        'test' => [
            'type'          => 'integer',
            'description'   => "ID of the specific test to perform (by default all tests are performed).",
            'default'       => 0
        ],
        'set' => [
            'type'          => 'string',
            'description'   => "Test file name without the .php extension. For recursive scopes, use the path relative to tests/.",
            'default'       => null
        ],
        'logs' => [
            'type'          => 'boolean',
            'description'   => "Embed logs in result",
            'default'       => false
        ]
    ],
    'response'      => [
        'content-type'  => 'application/json',
        'charset'       => 'utf-8',
        'accept-origin' => '*'
    ],
    'providers'     => ['context']
]);

/**
 * @var \equal\php\Context $context
 */
['context' => $context] = $providers;

$getTestFiles = static function(string $tests_root, string $scope): array {
    $recursive = $scope === '*' || str_ends_with($scope, '/*');
    $tests_path = $tests_root;
    if($scope !== '*' && !empty($scope)) {
        $tests_path .= '/'.($recursive ? substr($scope, 0, -2) : $scope);
    }

    $test_files = [];
    if(!$recursive) {
        if(is_dir($tests_path)) {
            foreach(glob($tests_path."/*.php") ?: [] as $filename) {
                $test_files[basename($filename, '.php')] = $filename;
            }
        }
        return $test_files;
    }

    $root_path = realpath($tests_root);
    $target_path = realpath($tests_path);
    if($root_path === false || $target_path === false || !is_dir($target_path)
        || ($target_path !== $root_path && !str_starts_with($target_path, $root_path.DIRECTORY_SEPARATOR))) {
        return [];
    }

    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($target_path, FilesystemIterator::SKIP_DOTS)
    );
    foreach($files as $file) {
        if($file->isFile() && $file->getExtension() === 'php') {
            $relative_path = substr($file->getPathname(), strlen($root_path) + 1);
            $set = substr(str_replace(DIRECTORY_SEPARATOR, '/', $relative_path), 0, -4);
            $test_files[$set] = $file->getPathname();
        }
    }
    ksort($test_files, SORT_STRING);
    return $test_files;
};

$test_files = $getTestFiles("packages/{$params['package']}/tests", $params['scope'] ?? '');

$failed = false;
$result = [];
foreach($test_files as $set => $filename) {
    if(isset($params['set']) && $params['set'] != $set) {
        continue;
    }
    $tests = [];
    include($filename);
    $tester = new Tester($tests);
    $body = $tester->test($params['test'])->toArray();
    if(isset($body['failed'])) {
        $failed = true;
    }
    $result[$set] = $body;
}

if($params['logs']) {
    $result['logs'] = file_get_contents(EQ_LOG_STORAGE_DIR.'/equal.log');
}

$context
    ->httpResponse()
    ->body($result)
    ->send();

// if at least one test failed, force non-zero exit code
if($failed) {
    exit(1);
}
