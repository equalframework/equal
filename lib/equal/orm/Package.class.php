<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\orm;

class Package {
    /**
     * @var string
     *
     */
    private $name;

    /**
     * @param string $package_name Name of the package.
     * @phpstan-ignore constructor.unusedParameter (kept for service-container compatibility)
     */
    public final function __construct(string $package_name) {

    }
}
