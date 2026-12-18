<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\error\Reporter;

$capture_reporter_entries = function(callable $report, int $mode = 0, int $level = 0, int $php_mask = 0) {
    $reporter = Reporter::getInstance();
    $debug_mode = new ReflectionProperty(Reporter::class, 'debug_mode');
    $debug_level = new ReflectionProperty(Reporter::class, 'debug_level');
    $original_mode = $debug_mode->getValue($reporter);
    $original_level = $debug_level->getValue($reporter);

    $log_path = EQ_LOG_STORAGE_DIR.'/equal.log';
    clearstatcache(true, $log_path);
    $offset = is_file($log_path) ? filesize($log_path) : 0;
    if($offset === false) {
        throw new RuntimeException('Unable to determine the Reporter log size.');
    }
    $prefix = 'reporter.test.'.bin2hex(random_bytes(8)).' ';

    $original_php_mask = error_reporting($php_mask);
    try {
        $debug_mode->setValue($reporter, $mode);
        $debug_level->setValue($reporter, $level);
        $report($prefix);
    }
    finally {
        $debug_mode->setValue($reporter, $original_mode);
        $debug_level->setValue($reporter, $original_level);
        error_reporting($original_php_mask);
    }

    $appended = file_get_contents($log_path, false, null, $offset);
    if($appended === false) {
        throw new RuntimeException('Unable to read appended Reporter log entries.');
    }

    $entries = [];
    foreach(explode(PHP_EOL, $appended) as $line) {
        $entry = json_decode($line, true);
        if(str_starts_with($entry['message'] ?? '', $prefix)) {
            $entry['message'] = substr($entry['message'], strlen($prefix));
            $entries[] = $entry;
        }
    }
    return $entries;
};

$tests = [
    '1001' => [
        'description' => 'Reporter logs system messages with debugging disabled and extracts their source prefix.',
        'act'         => function() use($capture_reporter_entries) {
            return $capture_reporter_entries(function($prefix) {
                Reporter::errorHandler(EQ_REPORT_SYSTEM, 'APP::'.$prefix.'system message');
            });
        },
        'assert'      => fn($entries) => count($entries) === 1
            && $entries[0]['level'] === 'SYSTEM'
            && $entries[0]['mode'] === 'APP'
            && $entries[0]['message'] === 'system message'
    ],

    '1002' => [
        'description' => 'Reporter maps PHP warnings and respects the PHP mask, debug mode, and debug level.',
        'act'         => function() use($capture_reporter_entries) {
            return $capture_reporter_entries(function($prefix) {
                Reporter::errorHandler(E_CORE_WARNING, 'SQL::'.$prefix.'masked severity');
                Reporter::errorHandler(E_WARNING, $prefix.'disabled mode');
                Reporter::errorHandler(E_NOTICE, 'SQL::'.$prefix.'disabled level');
                Reporter::errorHandler(E_WARNING, 'SQL::'.$prefix.'allowed warning');
            }, EQ_MODE_SQL, EQ_REPORT_WARNING, E_WARNING | E_NOTICE);
        },
        'assert'      => fn($entries) => count($entries) === 1
            && $entries[0]['level'] === 'WARNING'
            && $entries[0]['mode'] === 'SQL'
            && $entries[0]['message'] === 'allowed warning'
    ],

    '1003' => [
        'description' => 'Reporter records a throwable with its message, source location, and stack.',
        'act'         => function() use($capture_reporter_entries) {
            $source_line = 0;
            $entries = $capture_reporter_entries(function($prefix) use(&$source_line) {
                $exception = new RuntimeException($prefix.'handled exception');
                $source_line = $exception->getLine();
                Reporter::handleThrowable($exception);
            }, EQ_MODE_PHP, EQ_REPORT_ERROR);

            return [count($entries), $entries[0] ?? [], $source_line];
        },
        'assert'      => function($result) {
            [$count, $entry, $source_line] = $result;
            return $count === 1
                && $entry['level'] === 'ERROR'
                && $entry['mode'] === 'PHP'
                && $entry['message'] === 'handled exception'
                && $entry['file'] === __FILE__
                && $entry['line'] === $source_line
                && !empty($entry['stack']);
        }
    ],

    '1004' => [
        'description' => 'Reporter fatal() logs a fatal message and terminates execution.',
        'act'         => function() {
            $log_dir = sys_get_temp_dir().'/equal-reporter-'.bin2hex(random_bytes(8));
            $log_path = $log_dir.'/equal.log';
            if(!mkdir($log_dir, 0700)) {
                throw new RuntimeException('Unable to create the Reporter test log directory.');
            }

            try {
                // Run fatal() in a child process so its exit leaves the test runner active.
                $script = <<<'PHP'
                    define('equal\error\EQ_LOG_STORAGE_DIR', $argv[1]);
                    define('DEBUG_MODE', 1); // EQ_MODE_PHP
                    define('DEBUG_LEVEL', E_ERROR);
                    require 'eq.lib.php';

                    \equal\error\Reporter::getInstance()->fatal('fatal message');
                    echo 'execution continued';
                    PHP;

                $output_stream = tmpfile();
                if($output_stream === false) {
                    throw new RuntimeException('Unable to open a temporary stream for the Reporter test process.');
                }
                try {
                    $process = proc_open(
                        [PHP_BINARY, '-d', 'log_errors=0', '-r', $script, '--', $log_dir],
                        [1 => $output_stream, 2 => $output_stream],
                        $pipes,
                        EQ_BASEDIR
                    );
                    if(!is_resource($process)) {
                        throw new RuntimeException('Unable to start the Reporter test process.');
                    }

                    $exit_code = proc_close($process);
                    rewind($output_stream);
                    $output = stream_get_contents($output_stream);
                }
                finally {
                    fclose($output_stream);
                }

                $lines = is_file($log_path) ? file($log_path, FILE_IGNORE_NEW_LINES) : [];
                $entries = array_map(fn($line) => json_decode($line, true, 512, JSON_THROW_ON_ERROR), $lines);

                return [$exit_code, $output, $entries];
            }
            finally {
                if(is_file($log_path)) {
                    unlink($log_path);
                }
                rmdir($log_dir);
            }
        },
        'assert'      => function($result) {
            [$exit_code, $output, $entries] = $result;
            return $exit_code === 0
                && $output === 'fatal_error'
                && count($entries) === 1
                && $entries[0]['level'] === 'FATAL'
                && $entries[0]['mode'] === 'PHP'
                && $entries[0]['message'] === 'fatal message';
        }
    ],

    '1005' => [
        'description' => 'Reporter error() logs an error message and returns control to its caller.',
        'act'         => function() use($capture_reporter_entries) {
            return $capture_reporter_entries(function($prefix) {
                Reporter::getInstance()->error($prefix.'error message');
            }, EQ_MODE_PHP, EQ_REPORT_ERROR);
        },
        'assert'      => fn($entries) => count($entries) === 1
            && $entries[0]['level'] === 'ERROR'
            && $entries[0]['mode'] === 'PHP'
            && $entries[0]['message'] === 'error message'
    ],

    '1006' => [
        'description' => 'Reporter warning() logs a warning message and returns control to its caller.',
        'act'         => function() use($capture_reporter_entries) {
            return $capture_reporter_entries(function($prefix) {
                Reporter::getInstance()->warning($prefix.'warning message');
            }, EQ_MODE_PHP, EQ_REPORT_WARNING);
        },
        'assert'      => fn($entries) => count($entries) === 1
            && $entries[0]['level'] === 'WARNING'
            && $entries[0]['mode'] === 'PHP'
            && $entries[0]['message'] === 'warning message'
    ]
];
