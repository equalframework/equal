<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\orm\Package;

$tests = [
    '1001' => [
        'description' => 'The ORM Package class can be constructed with a package name.',
        'act' => fn() => new Package('core'),
        'assert' => fn($package) => $package instanceof Package
    ]
];
