<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\data\adapt\DataAdapterProviderSql;
use equal\db\DBConnector;
use equal\orm\ObjectManager;

// get listing of existing packages
$packages = eQual::run('get', 'config_packages');

[$params, $providers] = eQual::announce([
    'description'   => "Returns the schema of the specified package in standard SQL ('CREATE' statements with 'IF NOT EXISTS' clauses).",
    'params'        => [
        'package' => [
            'type'          => 'string',
            'description'   => 'Package for which we want SQL schema.',
            'selection'     => array_combine(array_values($packages), array_values($packages)),
            'required'      => true
        ],
        'full' => [
            'type'          => 'boolean',
            'description'   => 'Force the output to complete schema (i.e. all tables with all columns, even if already present in DB).',
            'default'       => false
        ]
    ],
    'response'      => [
        'content-type'  => 'application/json',
        'charset'       => 'utf-8'
    ],
    'constants'     => ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_DBMS'],
    'providers'     => ['context', 'orm']
]);

/**
 * @var \equal\php\Context          $context
 * @var \equal\orm\ObjectManager    $orm
 */
['context' => $context, 'orm' => $orm] = $providers;

eQual::run('do', 'test_db-access');

// retrieve connection object
$db = DBConnector::getInstance(constant('DB_HOST'), constant('DB_PORT'), constant('DB_NAME'), constant('DB_USER'), constant('DB_PASSWORD'), constant('DB_DBMS'))->connect();

if(!$db) {
    throw new Exception('missing_database', EQ_ERROR_INVALID_CONFIG);
}

$dap = new DataAdapterProviderSql();

$result = [];
$m2m_tables = [];

// get classes listing
$classes = eQual::run('get', 'config_classes', ['package' => $params['package']]);

// associative array with 2 levels, mapping tables with their list of columns
$map_processed_columns = [];
$map_processed_indexes = [];

foreach($classes as $class) {
    // get the full class name
    $entity = $params['package'].'\\'.$class;

    if(!class_exists($entity)) {
        throw new Exception("unknown class '{$entity}'", EQ_ERROR_UNKNOWN_OBJECT);
    }

    if(is_subclass_of($entity, \equal\orm\Model::class) && $entity::isAbstract()) {
        continue;
    }

    // retrieve the static instance of the entity
    $model = $orm->getModel($entity);

    if(!is_object($model)) {
        throw new Exception("unknown class '{$entity}'", EQ_ERROR_UNKNOWN_OBJECT);
    }

    // get the complete schema of the object (including special fields)
    $schema = $model->getSchema();

    // get the SQL table name
    $table = $orm->getObjectTableName($entity);

    // #memo - we cannot delete tables since it prevents keeping data across inherited classes

    // fetch existing column
    $columns = $db->getTableColumns($table);

    // if some columns already exist (we are enriching a table related to a class from which the current class inherits),
    // then we append only the columns that do not exit yet
    $result[] = $db->getQueryCreateTable($table);

    $columns_full = array_keys($schema);

    // retrieve list of fields that must be added to the schema
    $columns_diff = ($params['full']) ? $columns_full : array_diff($columns_full, $columns);

    foreach($columns_diff as $field) {
        // prevent processing a same column more than once
        if(isset($map_processed_columns[$table][$field])) {
            continue;
        }

        $map_processed_columns[$table][$field] = true;
        $raw_descriptor = $schema[$field];

        if($raw_descriptor['type'] == 'alias') {
            // skip non-stored alias fields
            continue;
        }

        $f = $model->getField($field);
        $descriptor = $f->getDescriptor();

        if($descriptor['type'] == 'one2many') {
            continue;
        }
        elseif($descriptor['type'] == 'many2many') {
            if(!isset($m2m_tables[$descriptor['rel_table']])) {
                $m2m_tables[$descriptor['rel_table']] = [ $descriptor['rel_foreign_key'],  $descriptor['rel_local_key'] ];
            }
            continue;
        }
        elseif($descriptor['type'] == 'computed') {
            if(!isset($descriptor['store']) || !$descriptor['store']) {
                // skip non-stored computed fields
                continue;
            }
        }

        $adapter = $dap->get($f->getContentType());
        if(!$adapter) {
            throw new Exception('unresolved_adapter', EQ_ERROR_INVALID_CONFIG);
        }

        $usage = $f->getUsage();
        $type = $adapter->castOutType($usage);
        if(!strlen($type)) {
            trigger_error("ORM::unresolved type for usage {$usage->getName()}", EQ_REPORT_DEBUG);
            throw new Exception('unresolved_sql_type', EQ_ERROR_INVALID_CONFIG);
        }

        $column_descriptor = [
                'type'      => $type,
                'null'      => true
            ];

        if($field == 'id') {
            continue;
            // #memo - id column is added at table creation (auto_increment + primary key)
        }
        elseif(in_array($field, array('creator','modifier'))) {
            $column_descriptor['null'] = false;
        }
        // generate SQL for column creation
        $result[] = $db->getQueryAddColumn($table, $field, $column_descriptor);

        // #memo - default is supported and handled by the ORM, not by the DBMS
        // if table already exists, set column value according to default, for all existing records
        if(count($columns) && isset($descriptor['default'])) {
            // #todo - computed defaults are not supported for existing objects
            $default = null;
            if(is_callable($descriptor['default'])) {
                // either a php function (or a function from the global scope) or a closure object
                if(is_object($descriptor['default'])) {
                    // default is a closure
                    $default = $descriptor['default']();
                }
            }
            elseif(!is_string($descriptor['default']) || !method_exists($model->getType(), $descriptor['default'])) {
                // default is a scalar value
                $default = $descriptor['default'];
            }
            $default = $adapter->adaptOut($default, $f->getUsage());
            $result[] = $db->getQuerySetRecords($table, [$field => $default]);
        }
    }

    // handle indexes - only at table creation / first init of the class
    if(count($columns_diff) === count($columns_full)) {
        $map_indexed_columns = [];
        if(method_exists($model, 'getUnique')) {
            $constraints = (array) $model->getResultingUniqueKeys();

            foreach($constraints as $unique_fields) {

                $unique_fields = (array) $unique_fields;
                // only keep fields that actually exist in schema
                $unique_fields = array_values(array_filter(
                    $unique_fields,
                    fn($field) => isset($schema[$field])
                ));

                if(empty($unique_fields)) {
                    continue;
                }

                $map_indexed_columns[$unique_fields[0]] = true;

                $index_name = $db->getCompositeIndexName($unique_fields);

                if(!isset($map_processed_indexes[$table][$index_name])) {
                    // create composite index
                    $result[] = $db->getQueryAddCompositeIndex($table, $unique_fields);
                    $map_processed_indexes[$table][$index_name] = true;
                }
            }
        }
        // second pass for fields with 'unique' attribute
        foreach($columns_diff as $field) {
            $descriptor = $schema[$field];
            // column uniqueness is handled by ORM, which will make SQL request for checking that column, so we create an additional index
            // #memo - index size is often limited to 100, so we ensure a usage is defined
            // #todo - we should make sure that the field definition does not imply an index size overflow
            if(isset($descriptor['unique']) && $descriptor['unique'] && isset($descriptor['usage'])) {
                if(isset($map_indexed_columns[$field])) {
                    continue;
                }
                $map_indexed_columns[$field] = true;

                if(!isset($map_processed_indexes[$table][$field])) {
                    $result[] = $db->getQueryAddIndex($table, $field);
                    $map_processed_indexes[$table][$field] = true;
                }
            }
        }
        if(method_exists($model, 'getIndexes')) {
            $indexes = (array) $model->getIndexes();

            foreach($indexes as $index_fields) {

                $index_fields = (array) $index_fields;

                // keep only fields present in schema
                $index_fields = array_values(array_filter(
                    $index_fields,
                    fn($field) => isset($schema[$field])
                ));

                if(empty($index_fields)) {
                    continue;
                }

                $map_indexed_columns[$index_fields[0]] = true;

                $index_name = $db->getCompositeIndexName($index_fields);

                if(!isset($map_processed_indexes[$table][$index_name])) {
                    $result[] = $db->getQueryAddCompositeIndex($table, $index_fields);
                    $map_processed_indexes[$table][$index_name] = true;
                }
            }
        }
        // add default index used by ORM searches
        $index_fields = ['model', 'state', 'deleted', 'id'];
        if(empty(array_diff($index_fields, array_keys($schema)))) {
            $index_name = $db->getCompositeIndexName($index_fields);

            if(!isset($map_processed_indexes[$table][$index_name])) {
                $result[] = $db->getQueryAddCompositeIndex($table, $index_fields);
                $map_processed_indexes[$table][$index_name] = true;
            }
        }
    }
}

foreach($m2m_tables as $table => $columns) {
    if(!isset($map_processed_columns[$table])) {
        $map_processed_columns[$table] = [];
    }
    // fetch existing columns
    $existing_columns = $db->getTableColumns($table);
    // create table if not exist
    $result[] = $db->getQueryCreateTable($table);
    if(!$params['full'] && count($existing_columns) && count(array_diff($columns, $existing_columns)) <= 0) {
        continue;
    }
    foreach($columns as $column) {
        if(in_array($column, $existing_columns)) {
            continue;
        }
        if(isset($map_processed_columns[$table][$column])) {
            continue;
        }

        $adapter = $dap->get('number/natural');

        // #memo - keep m2m keys nullable because another package can later use the relation table
        //  as a model table and model creation can temporarily leave relational fields unset;
        //  the ORM remains responsible for writing complete m2m rows
        $result[] = $db->getQueryAddColumn($table, $column, [
            'type'      => $adapter->castOutType(),
            'null'      => true
        ]);
        $map_processed_columns[$table][$column] = true;
    }
    $result[] = $db->getQueryAddUniqueConstraint($table, $columns);
    // add an empty record (required for JOIN conditions on empty tables)
    $result[] = $db->getQueryAddRecords($table, $columns, [array_fill(0, count($columns), 0)]);
}

// provide SQL schema as a JSON encoded SQL query
$context
    ->httpResponse()
    ->body(['result' => implode("\n", $result)])
    ->send();
