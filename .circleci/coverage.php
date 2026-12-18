<?php

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\Report\Html\Facade;

(static function (): void {
    $root = dirname(__DIR__);
    require (getenv('EQUAL_COVERAGE_AUTOLOAD') ?: $root.'/vendor/autoload.php');

    $filter = new Filter();
    $filter->includeDirectory($root.'/lib/equal');

    $coverage = new CodeCoverage((new Selector())->forLineCoverage($filter), $filter);
    $coverage->start('eQual core tests');

    // The test controller can call exit() when a test fails.
    register_shutdown_function(static function() use($coverage, $root): void {
        $coverage->stop();
        $output_dir = $root.'/cache/coverage';
        (new Facade())->process($coverage, $output_dir);

        $report = $coverage->getReport();
        $total_lines = $report->numberOfExecutableLines();
        $percentage = $total_lines > 0 ? 100 * $report->numberOfExecutedLines() / $total_lines : 0;
        file_put_contents($output_dir.'/percentage.txt', sprintf("%.12F\n", $percentage));
    });
})();
