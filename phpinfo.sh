#!/usr/bin/env bash

set -euo pipefail

json=false

case "${1:-}" in
    '')
        ;;
    --json|--json=true)
        json=true
        ;;
    --json=false)
        ;;
    -h|--help)
        printf '%s\n' \
            'Usage: packages/core/data/phpinfo.sh [--json[=true|false]]' \
            '' \
            'Outputs the current PHP configuration from the command line.'
        exit 0
        ;;
    *)
        printf 'ERROR: Unknown option: %s\n' "$1" >&2
        exit 1
        ;;
esac

PHPINFO_JSON=$json php <<'PHP'
<?php

ob_start();
phpinfo(INFO_GENERAL | INFO_CONFIGURATION | INFO_MODULES);
$output = ob_get_clean();

$info = [];
$section = '';
$subsection = null;

foreach(explode("\n", $output) as $line) {
    if(strlen(trim($line)) <= 0) {
        continue;
    }
    if(strpos($line, "\e[1m") !== false) {
        continue;
    }
    if(strpos($line, 'Directive =>') !== false) {
        continue;
    }
    if(strpos($line, '=>') === false) {
        if(strpos($line, '    ') !== false) {
            $subsection = trim($line);
        }
        else {
            if(strpos($line, ',') !== false) {
                continue;
            }
            $section = trim($line);
            $subsection = null;
        }
        continue;
    }

    if(!isset($info[$section])) {
        $info[$section] = [];
    }
    if($subsection && !isset($info[$section][$subsection])) {
        $info[$section][$subsection] = [];
    }

    [$key, $value] = explode('=>', $line, 2);
    $key = str_replace("\e[0m", '', trim($key));
    if($subsection) {
        $info[$section][$subsection][$key] = trim($value);
    }
    else {
        $info[$section][$key] = trim($value);
    }
}

if(getenv('PHPINFO_JSON') === 'true') {
    echo json_encode($info, JSON_PRETTY_PRINT);
    exit(0);
}

$index = 0;
foreach($info as $section => $content) {
    if($index > 0) {
        echo PHP_EOL;
    }
    echo $section.PHP_EOL;
    echo str_pad('', strlen($section), '-').PHP_EOL;
    foreach($content as $subsection => $value) {
        if(is_array($value)) {
            echo '    '.$subsection.PHP_EOL;
            echo '    '.str_pad('', strlen($subsection), '-').PHP_EOL;
            foreach($value as $key => $subsection_value) {
                echo '        '.str_pad($key, 41, ' ').'=> '.$subsection_value.PHP_EOL;
            }
        }
        else {
            echo '    '.str_pad($subsection, 41, ' ').'=> '.$value.PHP_EOL;
        }
    }
    ++$index;
}
PHP
