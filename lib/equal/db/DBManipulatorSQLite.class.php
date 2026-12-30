<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\db;

/**
 * DBManipulator implementation for MySQL server.
 *
 */
final class DBManipulatorSQLite extends DBManipulator {


    public static $types_associations = [
        'boolean'       => 'INTEGER',
        'integer'       => 'INTEGER',
        'float'         => 'REAL',
        'string'        => 'TEXT',
        'text'          => 'TEXT',
        'date'          => 'TEXT',
        'time'          => 'TEXT',
        'datetime'      => 'TEXT',
        'binary'        => 'BLOB',
        'many2one'      => 'INTEGER'
    ];

    public function getSqlType($type) {
        if(isset(self::$types_associations[$type])) {
            return self::$types_associations[$type];
        }
        return '';
    }

    public function select($db_name) {
        return $this->dbms_handler;
    }

    public function canConnect() {
        // by convention the DB file is the given DB_NAME with `.db` suffix
        $db_file = EQ_BASEDIR.'/bin/'.$this->db_name.'.db';

        if(file_exists($db_file)) {
            return is_writable($db_file);
        }

        return is_writable(EQ_BASEDIR.'/bin/');
    }

    /**
     * Open the DBMS connection.
     * This method is meant to assign a value to `$this->dbms_handler`.
     *
     * @param   boolean     $auto_select    'True' means create DB file if it does not exist (otherwise the connection fails).
     * @return  mixed       Return self object. Upon failure, returns false.
     * @access  public
     */
    public function connect($auto_select=true) {
        $result = true;
        if( !class_exists('SQLite3') ) {
            trigger_error('SQL::Missing mandatory driver (sqlite3).', EQ_REPORT_ERROR);
            throw new \Exception('missing_dependency', EQ_ERROR_INVALID_CONFIG);
        }

        // by convention the DB file is the given DB_NAME with `.db` suffix
        $db_file = EQ_BASEDIR.'/bin/'.$this->db_name.'.db';
        try {
            // if file does not exist yet, it is created (empty)
            $this->dbms_handler = new \SQLite3($db_file, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE, $this->password);
            // make sure PHP process waits when an exclusive transaction is pending
            $this->dbms_handler->busyTimeout(3000);
        }
        catch(\Exception $e) {
            $result = false;
            trigger_error("SQL::Error accessing DB file ($db_file)", EQ_REPORT_ERROR);
        }
        if(!$result) {
            return false;
        }
        return $this;
    }


    /**
     * Close the DBMS connection
     *
     * @return true
     */
    public function disconnect() {
        if(isset($this->dbms_handler)) {
            $this->dbms_handler->close();
            $this->dbms_handler = null;
        }
        $this->transaction_active = false;
        return true;
    }

    protected function doBeginTransaction() {
        return $this->dbms_handler->exec('BEGIN TRANSACTION');
    }

    protected function doCommitTransaction() {
        return $this->dbms_handler->exec('COMMIT');
    }

    protected function doRollbackTransaction() {
        return $this->dbms_handler->exec('ROLLBACK');
    }

    public function createDatabase($db_name) {
        // SQLite only supports 1 DB per file

        $query = "CREATE DATABASE IF NOT EXISTS $db_name";

        // SQLite supports only the UTF-8 character encoding
        /*

        if($this->charset) {
            $query .= " CHARACTER SET ".$this->charset;
        }
        if($this->collation) {
            $query .= " COLLATE ".$this->collation.';';
        }
        */
        $query .= ";";
        // $this->sendQuery($query);
    }

    public function getTables() {
        $tables = [];
        $query = "SHOW TABLES;";
        $res = $this->sendQuery($query);
        while ($row = $this->fetchRow($res)) {
            $tables[] = $row[0];
        }
        return $tables;
    }

    public function getTableSchema($table_name) {
        $schema = [];
        // expected properties: Field, Type, Collation, Null, Default (not used: Key, Extra, Privileges, Comment)
        $query = "SHOW FULL COLUMNS FROM `{$table_name}`;";
        $res = $this->sendQuery($query);
        while($row = $this->fetchArray($res)) {
            $field = $row['Field'];
            $schema[$field] = [
                'type'          => substr($row['Type'], 0, strpos($row['Type'].'(', '(')),
                'collation'     => $row['Collation'],
                'nullable'      => $row['Null'],
                'default'       => $row['Default']
            ];
        }
        return $schema;
    }

    public function getTableColumns($table_name) {
        $query = "PRAGMA table_info($table_name);";
        $res = $this->sendQuery($query);
        $columns = [];
        while ($row = $this->fetchArray($res)) {
            $columns[] = $row['name'];
        }
        return $columns;
    }

    public function getTableUniqueConstraints($table_name) {
        $query = "PRAGMA table_info($table_name);";
        $res = $this->sendQuery($query);
        $constraints = [];
        while ($row = $this->fetchArray($res)) {
            if($row['pk']) {
                $constraints[] = $row['name'];
            }
        }
        return $constraints;
    }

    public function getQueryCreateTable($table_name) {
        // #memo - autoincrement keyword make the autoincrement break !
        $query = "CREATE TABLE IF NOT EXISTS `{$table_name}` (id INTEGER PRIMARY KEY)";
        // SQLite supports only the UTF-8 character encoding
        /*
        if($this->charset) {
            $query .= " DEFAULT CHARSET=".$this->charset;
        }
        if($this->collation) {
            $query .= " COLLATE=".$this->collation;
        }
        */
        // #memo - we must add at least one column, so as a convention we add the id column
        return $query.";";
    }

    /**
     * Generates one or more SQL queries related to a column creation, according to given column definition.
     *
     * $def structure:
     * [
     *      'type'             => int(11),
     *      'null'             => false,
     *      'default'          => 0,
     *      'auto_increment'   => false,
     *      'primary'          => false,
     *      'index'            => false
     * ]
     */
    public function getQueryAddColumn($table_name, $column_name, $def) {
        $sql = "ALTER TABLE `{$table_name}` ADD COLUMN `{$column_name}` {$def['type']}";
        // set query according to primary key property
        if(isset($def['auto_increment']) && $def['auto_increment']) {
            $sql .= ' AUTO_INCREMENT';
        }
        // #memo - in SQLITE all fields non-nullable fields must have a default value
        if(isset($def['null']) && !$def['null']) {
            $sql .= ' NOT NULL DEFAULT 1';
        }
        // #memo - default is supported by ORM, not DBMS
        if(!isset($def['null']) || $def['null']) {
            // unless specified otherwise, all columns can be null (even if having a default value)
            $sql .= ' DEFAULT NULL';
        }

        $sql .= ';';

        if(isset($def['primary']) && $def['primary']) {
            $sql .= "ALTER TABLE `{$table_name}` ADD PRIMARY KEY (`{$column_name}`);";
        }
        return $sql;
    }

    public function getQueryAddIndex($table_name, $column) {
        return "CREATE INDEX IF NOT EXISTS idx_{$column} ON `{$table_name}` (`{$column}`);";
    }

    public function getQueryDropCompositeIndex($table_name, $columns) {
        $index_name = $this->getCompositeIndexName($columns);
        return "DROP INDEX IF EXISTS `{$index_name}`;";
    }

    public function getQueryAddUniqueConstraint($table_name, $columns) {
        return "CREATE UNIQUE INDEX ".implode('_', $columns)." ON {$table_name}(".implode(',', $columns).");";
    }

    public function getQueryAddRecords($table, $fields, $values) {
        $sql = '';
        if (!is_array($fields) || !is_array($values)) {
            trigger_error('SQL::'.__METHOD__.' : at least one parameter is missing', EQ_REPORT_ERROR);
            throw new \Exception('sql_invalid_parameter', EQ_ERROR_SQL);
        }
        $cols = '';
        $vals = '';
        foreach ($fields as $field) {
            $cols .= self::escapeIdentifier($field).',';
        }
        $cols = rtrim($cols, ',');
        foreach ($values as $val_array) {
            $vals .= '(';
            foreach($val_array as $val) {
                $vals .= $this->escapeValue($val).',';
            }
            $vals = rtrim($vals, ',').'),';
        }
        $vals = rtrim($vals, ',');
        if(strlen($cols) > 0 && strlen($vals) > 0) {
            // #memo - we ignore duplicate entries, if any
            $sql = 'INSERT OR IGNORE INTO '.self::escapeTableName($table)." ($cols) VALUES $vals;";
        }
        return $sql;
    }

    public function getQuerySetRecords($table, $fields) {
        $sql = '';
        // test values and types
        if(empty($table)) {
            trigger_error('SQL::'.__METHOD__." : unable to build sql query, parameter 'table' empty.", EQ_REPORT_ERROR);
            throw new \Exception('sql_invalid_parameter', EQ_ERROR_SQL);
        }
        if(empty($fields)) {
            trigger_error('SQL::'.__METHOD__." : unable to build sql query, parameter 'fields' empty.", EQ_REPORT_ERROR);
            throw new \Exception('sql_invalid_parameter', EQ_ERROR_SQL);
        }

        // UPDATE clause
        $sql = 'UPDATE '.self::escapeTableName($table);

        // SET clause
        $sql .= ' SET ';
        foreach ($fields as $key => $value) {
            $sql .= self::escapeIdentifier($key).'='.$this->escapeValue($value).', ';
        }
        $sql = rtrim($sql, ', ');
        return $sql.';';
    }

    /**
     * Sends a SQL query.
     *
     * @param string $query The query to send to the DBMS.
     * @return mixed|void Returns a resource identifier or -1 if the query was not executed correctly.
     * @throws \Exception
     */
    public function sendQuery($query) {
        trigger_error("SQL::$query", EQ_REPORT_DEBUG);

        if(!strlen($query)) {
            trigger_error("SQL::ignoring empty query", EQ_REPORT_DEBUG);
            return;
        }

        if(($result = $this->dbms_handler->query($query)) === false) {
            $error_msg = $this->dbms_handler->lastErrorMsg();
            trigger_error("SQL::error while executing query: {$error_msg}", EQ_REPORT_ERROR);
            throw new \Exception('sql_query_failure', EQ_ERROR_SQL);
        }
        // everything went well: perform additional operations (replication & info about query result)
        else {
            // update $affected_rows, $last_query, $last_id (depending on the performed operation)
            $sql_operation = strtolower((explode(' ', $query, 2))[0]);
            $this->setLastQuery($query);
            if($sql_operation == 'select' || $sql_operation == 'show') {
                $this->setAffectedRows($this->dbms_handler->changes());
            }
            else {
                // for WRITE operations, relay query to members of the replica
                if(in_array($sql_operation, ['insert', 'update', 'delete', 'drop', 'create'])) {
                    foreach($this->members as $member) {
                        $member->sendQuery($query);
                    }
                }
                if($sql_operation =='insert') {
                    $this->setLastId($this->dbms_handler->lastInsertRowID());
                }
                $this->setAffectedRows($this->dbms_handler->changes());
            }
        }
        return $result;
    }

    /**
     * @param \SQLite3Result|\ArrayIterator $result
     */
    public static function fetchRow($result) {
        if($result instanceof \ArrayIterator) {
            $row = $result->current();
            $result->next();
            return $row[SQLITE3_NUM] ?? false;
        }
        return $result->fetchArray(SQLITE3_NUM);
    }

    /**
     * @param \SQLite3Result|\ArrayIterator $result
     */
    public static function fetchArray($result) {
        if($result instanceof \ArrayIterator) {
            $row = $result->current();
            $result->next();
            return $row[SQLITE3_ASSOC] ?? false;
        }
        return $result->fetchArray(SQLITE3_ASSOC);
    }

    protected static function escapeIdentifier($identifier) {
        return '`' . str_replace('`', '``', (string) $identifier) . '`';
    }

    /**
     * Format a value for use in SQL.
     *
     * @param mixed $value
     * @return int|float|string
     */
    private function escapeValue($value) {
        $result = '';
        if(gettype($value) == 'string' && strlen($value) == 0) {
            $result = "''";
        }
        elseif(in_array(gettype($value), ['integer', 'double'])) {
            $result = $value;
        }
        elseif(gettype($value) == 'boolean') {
            $result = ($value)?'1':'0';
        }
        elseif(is_null($value)) {
            $result = 'NULL';
        }
        else {
            $value = (string) $value;
            // value is a field name
            if(strlen($value) && substr($value, 0, 1) == '`') {
                $result = self::escapeFieldName($value);
            }
            // value represents NULL SQL value
            elseif($value == 'null' || $value == 'NULL') {
                $result = 'NULL';
            }
            // value is any other kind of string
            else {
                $hex = self::extractBinaryHexadecimalValue($value);
                if(!is_null($hex)) {
                    // hexadecimal string that must be stored as a binary value
                    $result = "X'".$hex."'";
                }
                else {
                    // regular string that must be escaped
                    $result = "'".$this->dbms_handler->escapeString($value)."'";
                }
            }
        }
        return $result;
    }

    /**
     * Gets the SQL WHERE clause
     *
     * @param string $id_field
     * @param array $ids
     * @param array $conditions
     *
     * array( array( array(operand, operator, operand)[, array(operand, operator, operand) [, ...]]) [, array( array(operand, operator, operand)[, array(operand, operator, operand) [, ...]])])
     * array of several series of clauses joined by logical ANDs themselves joined by logical ORs : disjunctions of conjunctions
     * i.e.: (clause[, AND clause [, AND ...]) OR (clause[, AND clause [, AND ...])
     */
    private function getConditionClause($id_field, $ids, $conditions) {
        $sql = '';
        if(empty($conditions)) {
            $conditions = [[[]]];
        }
        for($j = 0, $max_j = count($conditions); $j < $max_j; ++$j) {
            if($j > 0 && strlen($sql) > 0) {
                $sql .= ') OR (';
            }
            if(!empty($ids)) {
                $conditions[$j][] = array($id_field, 'in', $ids);
            }
            for($i = 0, $max_i = count($conditions[$j]); $i < $max_i; ++$i) {
                if($i > 0 && strlen($sql) > 0) {
                    $sql .= ' AND ';
                }
                $cond = $conditions[$j][$i];
                if(!count($cond)) {
                    continue;
                }
                self::assertValidConditionOperator($cond[1] ?? null);
                // adjust the field syntax (if necessary)
                $cond[0] = self::escapeFieldName($cond[0]);
                // operator 'in' having a single value as right operand
                if((strcasecmp($cond[1], 'in') == 0 || strcasecmp($cond[1], 'not in') == 0) && !is_array($cond[2])) {
                    $cond[2] = (array) $cond[2];
                }
                // case-sensitive is the default behavior
                if(strcasecmp($cond[1], 'like') == 0) {
                    $cond[1] = 'LIKE';
                }
                // #todo - should we use `COLLATE NOCASE` ?
                if(strcasecmp($cond[1], 'ilike') == 0) {
                    // force sqlite to handle the field as a char (necessary for translations that are stored in a binary field)
                    $cond[0] = 'CAST('.$cond[0].' AS CHAR )';
                    $cond[1] = 'LIKE';
                }
                // format the value operand
                if(is_array($cond[2])) {
                    $value = '('.implode(',', array_map( [$this, 'escapeValue'], $cond[2] )).')';
                }
                else {
                    $value = $this->escapeValue($cond[2]);
                }
                // concatenate query string with current condition
                $sql .= $cond[0] . ' ' . $cond[1] . ' ' . $value;
            }
        }
        if(strlen($sql) > 0) {
            $sql = ' WHERE (' . $sql . ')';
        }
        return $sql;
    }

    public function getRecords($tables, $fields=NULL, $ids=NULL, $conditions=NULL, $id_field='id', $order=[], $start=0, $limit=0) {
        // cast tables to an array (passing a single table is accepted)
        if(!is_array($tables)) {
            $tables = (array) $tables;
        }
        // in case fields is not null ans is not an array, cast it to an array (passing a single field is accepted)
        if(isset($fields) && !is_array($fields)) {
            $fields = (array) $fields;
        }
        // in case ids is not null ans is not an array, cast it to an array (passing a single id is accepted)
        if(isset($ids) && !is_array($ids)) {
            $ids = (array) $ids;
        }

        // test values and types
        if(empty($tables)) {
            trigger_error('SQL::'.__METHOD__." : unable to build sql query, parameter 'tables' array is empty.", EQ_REPORT_ERROR);
            throw new \Exception('sql_invalid_parameter', EQ_ERROR_SQL);
        }
        /* irrelevant
        if(!empty($fields) && !is_array($fields)) throw new \Exception('sql_invalid_parameter', EQ_ERROR_SQL);
        if(!empty($ids) && !is_array($ids)) throw new \Exception('sql_invalid_parameter', EQ_ERROR_SQL);
        */
        if(!empty($conditions) && !is_array($conditions)) {
            trigger_error('SQL::'.__METHOD__." : unable to build sql query, parameter 'conditions' is not an array.", EQ_REPORT_ERROR);
            throw new \Exception('sql_invalid_parameter', EQ_ERROR_SQL);
        }

        // SELECT clause
        // we could add the following directive for better performance (disabled to maximize code portability)
        // $sql = 'SELECT SQL_CALC_FOUND_ROWS ';
        $sql = 'SELECT DISTINCT ';
        if(empty($fields)) {
            $sql .= '*';
        }
        else {
            $selection = [];
            foreach($fields as $field) {
                $selection[] = self::escapeFieldName($field);
            }
            $sql .= implode(',', $selection);
        }

        // FROM clause
        $sql .= ' FROM ';
        foreach($tables as $table_alias => $table_name) {
            $sql .= self::escapeTableName($table_name);
            if(!is_numeric($table_alias)) {
                $sql .= ' as '.self::escapeIdentifier($table_alias);
            }
            $sql .= ', ';
        }
        $sql = rtrim($sql, ' ,');

        // WHERE clause
        $sql .= $this->getConditionClause($id_field, $ids, $conditions);

        // order clause
        if(!empty($order)) {
            $order_clause = [];
            if(!is_array($order)) {
                $order = [$order => 'ASC'];
            }
            foreach($order as $field => $sort) {
                $order_clause[] = self::escapeFieldName($field).' '.self::normalizeSortDirection($sort);
            }
            $sql .= ' ORDER BY '.implode(',', $order_clause);
        }

        // LIMIT clause
        if($limit) {
            $sql .= sprintf(" LIMIT %d, %d", $start, $limit);
        }
        return $this->sendQuery($sql);
    }

    public function setRecords($table, $ids, $fields, $conditions=null, $id_field='id'){
        $sql = rtrim($this->getQuerySetRecords($table, $fields), ';');
        $sql .= $this->getConditionClause($id_field, $ids, $conditions);
        return $this->sendQuery($sql);
    }

    public function addRecords($table, $fields, $values) {
        $sql = $this->getQueryAddRecords($table, $fields, $values);
        return $this->sendQuery($sql);
    }

    public function deleteRecords($table, $ids, $conditions=null, $id_field='id') {
        // delete clause
        $sql = 'DELETE FROM '.self::escapeTableName($table);
        // where clause
        $sql .= $this->getConditionClause($id_field, $ids, $conditions);
        return $this->sendQuery($sql);
    }

    /**
     * Read and increment values within the same transaction, returning the original rows.
     */
    public function incRecords($table, $ids, $field, $increment, $id_field='id') {
        if(empty($ids)) {
            return new \ArrayIterator([]);
        }

        $table_name = self::escapeTableName($table);
        $id_column_name = self::escapeIdentifier($id_field);
        $field_column_name = self::escapeIdentifier($field);
        $ids_values = implode(',', array_map([$this, 'escapeValue'], (array) $ids));
        $increment_value = $this->escapeValue($increment);
        $has_own_transaction = !$this->inTransaction();

        if($has_own_transaction) {
            $this->beginTransaction();
        }

        try {
            $result = $this->sendQuery("SELECT {$id_column_name}, {$field_column_name} FROM {$table_name} WHERE {$id_column_name} IN ({$ids_values});");
            // Read the entire result before modifying the table on the same connection.
            $rows = [];
            try {
                $columns = [$result->columnName(0), $result->columnName(1)];
                while(($row = $result->fetchArray(SQLITE3_NUM)) !== false) {
                    $rows[] = [SQLITE3_NUM => $row, SQLITE3_ASSOC => array_combine($columns, $row)];
                }
            }
            finally {
                $result->finalize();
            }

            $update = $this->sendQuery("UPDATE {$table_name} SET {$field_column_name} = {$field_column_name} + {$increment_value} WHERE {$id_column_name} IN ({$ids_values});");
            $update->finalize();
            if($has_own_transaction) {
                $this->commitTransaction();
            }
            return new \ArrayIterator($rows);
        }
        catch(\Throwable $e) {
            if($has_own_transaction && $this->inTransaction()) {
                $this->rollbackTransaction();
            }
            throw $e;
        }
    }

}
