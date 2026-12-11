<?php

/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/
namespace core\test;

use equal\orm\Model;

/**
 * @property string $name rest
 * @property string $login
 * @property string $username test bonjour 1 24 5d  344 555  666
 */
class Test extends Model
{
    public static function getDescription() {
        return "Test-only model used by the framework integration suites.";
    }

    public static function getColumns()
    {
        return [
            'string_short' => [
                'type'          => 'string',
                'usage'         => 'text/plain:9',
                'dependents'    => ['tests1_ids' => ['test']]
            ],

            'string_currency' => [
                'type'      => 'string',
                'usage'     => 'currency'
            ],

            'float_amount' => [
                'type'      => 'float',
                'usage'     => 'amount/money'
            ],

            'datetime' => [
                'type'      => 'datetime'
            ],

            'tests1_ids' => [
                'type'              => 'one2many',
                'foreign_object'    => 'core\test\Test1',
                'foreign_field'     => 'test_id'
            ],

            'tests1_m2m_ids' => [
                'type'              => 'many2many',
                'foreign_object'    => 'core\test\Test1',
                'foreign_field'     => 'tests_m2m_ids',
                'rel_table'         => 'core_test_rel_test_test1',
                'rel_local_key'     => 'test_id',
                'rel_foreign_key'   => 'test1_id'
            ],

        ];
    }
}
