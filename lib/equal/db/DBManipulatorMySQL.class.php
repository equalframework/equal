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
final class DBManipulatorMySQL extends DBManipulator {


    public static $types_associations = [
        'boolean'       => 'tinyint(4)',        // 1 byte
        'integer'       => 'int(11)',           // 4 bytes
        'float'         => 'decimal(10,2)',     // 5 bytes
        'string'        => 'varchar(255)',      // 255 bytes
        'text'          => 'longtext',          // max 4 GB
        'date'          => 'date',              // 3 bytes
        'time'          => 'time',              // 3 bytes
        'datetime'      => 'datetime',          // 8 bytes
        'binary'        => 'longblob',          // max 4GB
        'many2one'      => 'int(11)'            // 4 bytes
    ];

    public function getSqlType($type) {
        if(isset(self::$types_associations[$type])) {
            return self::$types_associations[$type];
        }
        return '';
    }

    public function select($db_name) {
        return mysqli_select_db($this->dbms_handler, $db_name);
    }

    /**
     * Open the DBMS connection.
     * This method is meant to assign a value to `$this->dbms_handler`.
     *
     * @param   boolean     $auto_select	Automatically connect to provided database (otherwise the connection is established only with the DBMS server)
     * @return  mixed       Return self object. Upon failure, returns false.
     * @access  public
     */
    public function connect($auto_select=true) {
        $result = false;
        if($this->canConnect()) {
            if($auto_select) {
                if($this->dbms_handler = mysqli_connect($this->host, $this->user_name, $this->password, $this->db_name, $this->port)) {
                    if($result = $this->select($this->db_name)) {
                        $query = 'set names '.$this->charset;
                        $query .= ($this->collation)?' collate '.$this->collation:'';
                        mysqli_query($this->dbms_handler, $query);
                        $result = true;
                    }
                }
            }
            else {
                if($this->dbms_handler = mysqli_connect($this->host, $this->user_name, $this->password, '', $this->port)) {
                    $result = true;
                }
            }
            foreach($this->members as $member) {
                if($member->connect($auto_select) === false) {
                    $result = false;
                    break;
                }
            }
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
            mysqli_close($this->dbms_handler);
            $this->dbms_handler = null;
            foreach($this->members as $member) {
                $member->disconnect();
            }
        }
        $this->transaction_active = false;
        return true;
    }

    protected function doBeginTransaction() {
        return mysqli_begin_transaction($this->dbms_handler);
    }

    protected function doCommitTransaction() {
        return mysqli_commit($this->dbms_handler);
    }

    protected function doRollbackTransaction() {
        return mysqli_rollback($this->dbms_handler);
    }

    public function createDatabase($db_name) {
        $query = "CREATE DATABASE IF NOT EXISTS $db_name";
        if($this->charset) {
            $query .= " CHARACTER SET ".$this->charset;
        }
        if($this->collation) {
            $query .= " COLLATE ".$this->collation.';';
        }
        $query .= ";";
        $this->sendQuery($query);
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
        $query = "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='{$this->db_name}' AND TABLE_NAME = '$table_name';";
        $res = $this->sendQuery($query);
        $columns = [];
        while ($row = $this->fetchArray($res)) {
            $columns[] = $row['COLUMN_NAME'];
        }
        return $columns;
    }

    public function getTableUniqueConstraints($table_name) {
        $query = "SELECT * FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = '{$this->db_name}' AND TABLE_NAME = '$table_name' AND CONSTRAINT_TYPE = 'UNIQUE';";
        $res = $this->sendQuery($query);
        $constraints = [];
        while ($row = $this->fetchArray($res)) {
            $constraint = $row['CONSTRAINT_NAME'];
            $constraints[] = $constraint;
        }
        return $constraints;
    }

    public function getQueryCreateTable($table_name) {
        $query = "CREATE TABLE IF NOT EXISTS `{$table_name}` (`id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY)";
        if($this->charset) {
            $query .= " DEFAULT CHARSET=".$this->charset;
        }
        if($this->collation) {
            $query .= " COLLATE=".$this->collation;
        }
        // #memo - we must add at least one column, so as a convention we add the id column
        return $query.";";
    }

    public function getQueryAddColumn($table_name, $column_name, $def) {
        $sql = "ALTER TABLE `{$table_name}` ADD COLUMN `{$column_name}` {$def['type']}";
        if(isset($def['null']) && !$def['null']) {
            $sql .= ' NOT NULL';
        }
        // set query according to primary key property
        if(isset($def['auto_increment']) && $def['auto_increment']) {
            $sql .= ' AUTO_INCREMENT';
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
        return "ALTER TABLE `{$table_name}` ADD INDEX(`".$column."`);";
    }

    public function getQueryAddCompositeIndex($table_name, $columns) {
        $index_name = $this->getCompositeIndexName($columns);
        $cols = array_map(fn($c) => "`{$c}`", $columns);
        $cols_sql = implode(',', $cols);
        return "ALTER TABLE `{$table_name}` ADD INDEX `{$index_name}` ({$cols_sql});";
    }

    public function getQueryDropCompositeIndex($table_name, $columns) {
        $index_name = $this->getCompositeIndexName($columns);
        return "ALTER TABLE `{$table_name}` DROP INDEX `{$index_name}`;";
    }

    public function getQueryAddUniqueConstraint($table_name, $columns) {
        return "ALTER TABLE `{$table_name}` ADD CONSTRAINT ".implode('_', $columns)." UNIQUE (`".implode('`,`', $columns)."`);";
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
            $sql = 'INSERT IGNORE INTO '.self::escapeTableName($table)." ($cols) VALUES $vals;";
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
        foreach($fields as $key => $value) {
            $sql .= self::escapeIdentifier($key).'='.$this->escapeValue($value).', ';
        }
        $sql = rtrim($sql, ', ');
        return $sql.';';
    }

    /**
     * Sends a SQL query.
     *
     * @param string $query
     * @return bool|mixed|\mysqli_result|void
     * @throws \Exception
     */
    public function sendQuery($query) {
        trigger_error("SQL::$query", EQ_REPORT_DEBUG);

        if(!strlen($query)) {
            trigger_error("SQL::ignoring empty query", EQ_REPORT_DEBUG);
            return;
        }

        try {
            if(($result = mysqli_query($this->dbms_handler, $query)) === false) {
                $error_msg = mysqli_error($this->dbms_handler);
                trigger_error("SQL::error while executing query: {$error_msg}", EQ_REPORT_ERROR);
                throw new \Exception('sql_query_failure', EQ_ERROR_SQL);
            }
            // everything went well: perform additional operations (replication & info about query result)
            else {
                // update $affected_rows, $last_query, $last_id (depending on the performed operation)
                $sql_operation = strtolower((explode(' ', $query, 2))[0]);
                $this->setLastQuery($query);
                if($sql_operation == 'select' || $sql_operation == 'show') {
                    $this->setAffectedRows(mysqli_num_rows($result));
                }
                else {
                    // for WRITE operations, relay query to members of the replica
                    if(in_array($sql_operation, ['insert', 'update', 'delete', 'drop', 'create'])) {
                        foreach($this->members as $member) {
                            $member->sendQuery($query);
                        }
                    }
                    if($sql_operation =='insert') {
                        $this->setLastId(mysqli_insert_id($this->dbms_handler));
                    }
                    $this->setAffectedRows(mysqli_affected_rows($this->dbms_handler));
                }
            }
        }
        catch(\Exception $e) {
            if($e->getMessage() !== 'sql_query_failure' || $e->getCode() !== EQ_ERROR_SQL) {
                trigger_error('SQL::'.__METHOD__.' : query failure ('.$e->getCode().'): '.$e->getMessage(), EQ_REPORT_ERROR);
            }
            throw new \Exception('sql_query_failure', EQ_ERROR_SQL);
        }
        return $result;
    }

    public static function fetchRow($result) {
        return mysqli_fetch_row($result);
    }

    public static function fetchArray($result) {
        return mysqli_fetch_array($result, MYSQLI_ASSOC);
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
            $result = ($value) ? '1' : '0';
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
                    $result = "UNHEX('" . $hex . "')";
                }
                else {
                    // regular string that must be escaped
                    $result = "'" . mysqli_real_escape_string($this->dbms_handler, $value) . "'";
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
                // case-sensitive comparison ('like' operator)
                if(strcasecmp($cond[1], 'like') == 0) {
                    // force mysql to convert field to binary (result will be case-sensitive comparison)
                    $cond[0] = 'BINARY '.$cond[0];
                    $cond[1] = 'LIKE';
                }
                // ilike operator does not exist in MySQL
                if(strcasecmp($cond[1], 'ilike') == 0) {
                    // force mysql to handle the field as a char (necessary for translations that are stored in a binary field)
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
                $sql .= $cond[0].' '.$cond[1].' '.$value;
            }
        }
        if(strlen($sql) > 0) {
            $sql = ' WHERE ('.$sql.')';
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
            trigger_error('SQL::'.__METHOD__." : unable to build sql query, parameter 'tables' is empty.", EQ_REPORT_ERROR);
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
     * Fetch and increment the column of a series of records in a single operation.
     *
     * The selected rows are locked until the active transaction is completed. When called outside
     * a transaction, this method starts and commits its own transaction to keep the operation atomic.
     */
    public function incRecords($table, $ids, $field, $increment, $id_field='id') {
        if(empty($ids)) {
            return new \ArrayIterator([]);
        }

        $table_name = self::escapeTableName($table);
        $id_column_name = self::escapeFieldName($id_field);
        $field_column_name = self::escapeFieldName($field);
        $ids_values = implode(',', array_map([$this, 'escapeValue'], (array) $ids));
        $increment_value = $this->escapeValue($increment);

        $has_own_transaction = !$this->inTransaction();

        if($has_own_transaction) {
            $this->beginTransaction();
        }

        try {
            $res = $this->sendQuery(
                "SELECT {$id_column_name}, {$field_column_name} FROM {$table_name} WHERE {$id_column_name} IN ({$ids_values}) FOR UPDATE;"
            );
            $this->sendQuery(
                "UPDATE {$table_name} SET {$field_column_name} = {$field_column_name} + {$increment_value} WHERE {$id_column_name} IN ({$ids_values});"
            );
            if($has_own_transaction) {
                $this->commitTransaction();
            }
            return $res;
        }
        catch(\Throwable $e) {
            if($has_own_transaction && $this->inTransaction()) {
                $this->rollbackTransaction();
            }
            throw $e;
        }
    }
}
