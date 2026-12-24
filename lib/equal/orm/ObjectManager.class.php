<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\orm;

use equal\organic\Service;
use equal\db\DBConnector;
use equal\fs\FSManipulator;
use \Exception as Exception;


class ObjectManager extends Service {

    /**
     * Buffer for storing objects values as they are loaded.
     * Structure is defined this way: `$cache[$class][$oid][$lang][$field]`
     * Only methods load() and update() update its values.
     * @var array
     */
    private $cache;

    /** @var bool Whether this ORM owns the current transition transaction. */
    private $transition_transaction_active = false;

    /** @var \Throwable|null Failure of a nested transition, even if a caller catches it. */
    private $transition_error = null;

    /**
     * Array for remembering which methods have been invoked during an 'update' cycle
     * @var array
     */
    private $object_methods;

    /**
     * Array for keeping track of identifiers matching actual objects
     * Structure is defined this way: `$identifiers[$object_class][$object_id] = true;`
     * @var array
     */
    private $identifiers;

    /**
     * Array holding static instances of models (i.e. one object of each class having fields set to default values)
     * @var array
     */
    private $models;

    /**
     * Array holding static fields instances
     * @var array
     */
    private $fields;

    /**
     * Array holding names of defined packages (folders under /package directory)
     * @var array|null
     */
    private $packages;

    /**
     * String holding the serialized value of the latest error that occurred (to be used in addition with error codes)
     * @var string
     */
    private $last_error;

    /**
     * DB connector instance
     * @var DBConnector
     */
    private $db;

    public static $virtual_types = ['alias'];
    public static $simple_types  = ['boolean', 'integer', 'float', 'string', 'text', 'date', 'time', 'datetime', 'file', 'binary', 'many2one', 'array'];
    public static $complex_types = ['one2many', 'many2many', 'computed'];

    /**
     * #dev-2.0 - 'dependencies' has been deprecated in favor to 'dependents'
     */
    public static $valid_attributes = [
        'alias'         => array('description', 'help', 'type', 'visible', 'default', 'usage', 'alias', 'required', 'deprecated'),
        'boolean'       => array('description', 'help', 'type', 'visible', 'default', 'dependencies', 'dependents', 'readonly', 'usage', 'required', 'deprecated', 'onupdate', 'generation', 'pattern'),
        'integer'       => array('description', 'help', 'type', 'visible', 'default', 'dependencies', 'dependents', 'readonly', 'usage', 'required', 'deprecated', 'onupdate', 'selection', 'unique', 'generation', 'pattern'),
        'float'         => array('description', 'help', 'type', 'visible', 'default', 'dependencies', 'dependents', 'readonly', 'usage', 'required', 'deprecated', 'onupdate', 'selection', 'precision', 'generation', 'pattern'),
        'string'        => array('description', 'help', 'type', 'visible', 'default', 'dependencies', 'dependents', 'readonly', 'usage', 'required', 'deprecated', 'onupdate', 'multilang', 'selection', 'unique', 'generation', 'pattern', 'sensitive'),
        'text'          => array('description', 'help', 'type', 'visible', 'default', 'dependencies', 'dependents', 'readonly', 'usage', 'required', 'deprecated', 'onupdate', 'multilang', 'generation', 'pattern'),
        'date'          => array('description', 'help', 'type', 'visible', 'default', 'dependencies', 'dependents', 'readonly', 'usage', 'required', 'deprecated', 'onupdate', 'generation', 'pattern'),
        'time'          => array('description', 'help', 'type', 'visible', 'default', 'dependencies', 'dependents', 'readonly', 'usage', 'required', 'deprecated', 'onupdate', 'generation', 'pattern'),
        'datetime'      => array('description', 'help', 'type', 'visible', 'default', 'dependencies', 'dependents', 'readonly', 'usage', 'required', 'deprecated', 'onupdate', 'generation', 'pattern'),
        'file'          => array('description', 'help', 'type', 'visible', 'default', 'dependencies', 'dependents', 'readonly', 'usage', 'required', 'deprecated', 'onupdate', 'multilang'),
        'binary'        => array('description', 'help', 'type', 'visible', 'default', 'dependencies', 'dependents', 'readonly', 'usage', 'required', 'deprecated', 'onupdate', 'multilang'),
        'many2one'      => array('description', 'help', 'type', 'visible', 'default', 'dependencies', 'dependents', 'readonly', 'required', 'deprecated', 'foreign_object', 'domain', 'onupdate', 'ondelete', 'multilang'),
        'one2many'      => array('description', 'help', 'type', 'visible', 'default', 'dependencies', 'dependents', 'readonly', 'deprecated', 'foreign_object', 'foreign_field', 'domain', 'onupdate', 'ondetach', 'order', 'sort'),
        'many2many'     => array('description', 'help', 'type', 'visible', 'default', 'dependencies', 'dependents', 'readonly', 'deprecated', 'foreign_object', 'foreign_field', 'rel_table', 'rel_local_key', 'rel_foreign_key', 'domain', 'onupdate'),
        'computed'      => array('description', 'help', 'type', 'visible', 'default', 'dependencies', 'dependents', 'readonly', 'deprecated', 'result_type', 'usage', 'function', 'relation', 'onupdate', 'onrevert', 'store', 'instant', 'multilang', 'domain', 'selection', 'foreign_object', 'generation', 'pattern', 'sensitive')
    ];

    public static $mandatory_attributes = [
        'alias'         => array('type', 'alias'),
        'boolean'       => array('type'),
        'integer'       => array('type'),
        'float'         => array('type'),
        'string'        => array('type'),
        'text'          => array('type'),
        'date'          => array('type'),
        'time'          => array('type'),
        'datetime'      => array('type'),
        'binary'        => array('type'),
        'file'          => array('type'),
        'many2one'      => array('type', 'foreign_object'),
        'one2many'      => array('type', 'foreign_object', ['foreign_field', 'domain']),
        'many2many'     => array('type', 'foreign_object', 'foreign_field', 'rel_table', 'rel_local_key', 'rel_foreign_key'),
        'computed'      => array('type', 'result_type', ['function', 'relation'])
    ];

    public static $valid_operators = [
        'boolean'       => array('=', '<>', '<', '>', 'in', 'is', 'is not'),
        'integer'       => array('in', 'not in', '=', '<>', '<', '>', '<=', '>=', 'is', 'is not'),
        'float'         => array('in', 'not in', '=', '<>', '<', '>', '<=', '>=', 'is', 'is not'),
        'string'        => array('like', 'ilike', 'in', 'not in', '=', '<>', 'is', 'is not'),
        'text'          => array('is', 'is not'),
        'date'          => array('=', '<>', '<', '>', '<=', '>=', 'like', 'is', 'is not'),
        'time'          => array('=', '<>', '<', '>', '<=', '>=', 'is', 'is not'),
        'datetime'      => array('=', '<>', '<', '>', '<=', '>=', 'is', 'is not'),
        /* #deprecated - use binary */
        'file'          => array('like', 'ilike', '=', 'is', 'is not'),
        'binary'        => array('like', 'ilike', '=', 'is', 'is not'),
        // #memo - for convenience, 'contains' is allowed for many2one and many2many fields (in such case 'contains' operator means 'list contains *at least one* of the following ids')
        'many2one'      => array('is', 'is not', 'in', 'not in', '=', '<>', '<', '>', '<=', '>=', 'contains'),
        'one2many'      => array('contains'),
        'many2many'     => array('contains'),
    ];

    public static $valid_inject_params = [
        'om', 'orm',
        'ids', 'oids', 'values', 'lang', 'self',
        'report', 'auth', 'access', 'context', 'validate', 'adapt', 'route', 'log', 'cron', 'dispatch', 'db'
    ];

    /**
     * Mapping of ORM types with their sized notations.
     *
     * ORM types: boolean, integer, float, string
     *
     * Size is expressed this way: type[(length|precision[,scale])]
     * and focus on the storage, in bytes, to allocate (rather than what value range can actually be stored).
     *
     * Each DBManipulator Service is in charge of converting ORM types matching its own native type.
     * Types that are ambiguous regarding their size (string, text, binary) or require additional info (decimal place for real numbers representations).
     * All ORM types have an equivalent in SQL.
     *
     * #todo - deprecate
     */
    public static $types_associations = [
        'integer'       => 'integer(4)',        // 4 bytes integer
        'float'         => 'float(10,4)',       // 10 digits float holding 4 decimal digits
        'string'        => 'string(255)',       // 255 bytes string
        'text'          => 'string(32000)',     // 32 kilobytes string
        'binary'        => 'binary(64000000)'   // 64MB binary value
    ];

    public const EVENTS_CLASS_ONAFTERCREATE         = 1;
    public const EVENTS_CLASS_ONCREATE              = self::EVENTS_CLASS_ONAFTERCREATE;

    public const EVENTS_CLASS_ONBEFOREINSTANTIATE   = 2;
    public const EVENTS_CLASS_ONAFTERINSTANTIATE    = 4;
    public const EVENTS_CLASS_ONINSTANTIATE         = self::EVENTS_CLASS_ONAFTERINSTANTIATE;

    public const EVENTS_CLASS_ONBEFOREUPDATE        = 8;
    public const EVENTS_CLASS_ONAFTERUPDATE         = 16;
    public const EVENTS_CLASS_ONUPDATE              = self::EVENTS_CLASS_ONAFTERUPDATE;

    public const EVENTS_CLASS_ONBEFOREDELETE        = 32;
    public const EVENTS_CLASS_ONAFTERDELETE         = 64;
    public const EVENTS_CLASS_ONDELETE              = self::EVENTS_CLASS_ONBEFOREDELETE;

    public const EVENTS_FIELD_ONCREATE              = 128;
    public const EVENTS_FIELD_ONUPDATE              = 256;
    public const EVENTS_FIELD_ONREVERT              = 512;

    public const EVENTS_ALL                         = 1023;

    private $enabled_events;


    public function enableEvents($events_mask = self::EVENTS_ALL) {
        $this->enabled_events |= $events_mask;
    }

    public function disableEvents($events_mask = self::EVENTS_ALL) {
        $previous = $this->enabled_events;
        $this->enabled_events &= ~$events_mask;
        return $previous;
    }

    /**
     * @param DBConnector $db  Instance of the Service allowing connection to DBMS (connection might not be established yet).
     */
    protected function __construct(DBConnector $db) {
        $this->db = &$db;
        $this->packages = null;
        $this->cache = [];
        $this->models = [];
        $this->object_methods = [];
        $this->last_error = '';
        $this->enabled_events = self::EVENTS_ALL;
    }

    public function __clone() {
        trigger_error("ORM::__clone: instance is being copied.", EQ_REPORT_ERROR);
    }

    public function __destruct() {
        // close DB connection, if open
        if($this->db && $this->db->connected()) {
            $this->db->disconnect();
        }
    }

    public static function constants() {
        return ['DEFAULT_LANG', 'UPLOAD_MAX_FILE_SIZE', 'FILE_STORAGE_MODE', 'DRAFT_ENABLED', 'DRAFT_VALIDITY', 'ORM_EVENTS_FORCE_ONUPDATE_AT_CREATION'];
    }

    /**
     * @deprecated  use a DBConnector instance instead
     */
    public function getDB() {
        return $this->db;
    }

    /**
     * Provide the db handler (DBConnector instance).
     * If the connection hasn't been established yet, tries to connect to DBMS.
     *
     * @return DBConnector
     */
    private function getDbHandler() {
        // open DB connection, if not connected yet
        if(!$this->db->connected()) {
            if($this->db->connect() === false) {
                // fatal error
                trigger_error("ORM::".'Unable to establish connection to database: check connection parameters '.
                        '(possibles reasons: non-supported DBMS, unknown database name, incorrect username or password, DB offline, ...)',
                        EQ_REPORT_ERROR
                    );
                throw new Exception("connection_failed", EQ_ERROR_INVALID_CONFIG);
            }
        }
        return $this->db;
    }

    public function __toString() {
        return "ObjectManager instance";
    }

    /**
     * Returns the list of installed packages, based on directories present in the /packages directory.
     *
     * @return string[]     Array of packages names (string).
     */
    public function getPackages() {
        if(!$this->packages) {
            $this->packages = [];
            $package_directory = EQ_BASEDIR.'/packages';
            if(is_dir($package_directory) && ($list = scandir($package_directory))) {
                foreach($list as $node) {
                    if(is_dir($package_directory.'/'.$node)
                    && !in_array($node, array('.', '..'))
                    && !in_array($node, $this->packages)) {
                        $this->packages[] = $node;
                    }
                }
            }
        }
        return $this->packages;
    }

    private function isValidClassName($class): bool {
        if(!is_string($class) || ($class = ltrim($class, '\\')) === '') {
            return false;
        }

        foreach(explode('\\', $class) as $part) {
            if(!preg_match('/\A[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*\z/', $part)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Loads the specified object class without instantiating it.
     *
     * @param   string       $class      The full name of the class with its namespace.
     * @throws  Exception
     */
    private function loadObjectClass($class) {
        if(class_exists($class, false)) {
            return;
        }

        if(!$this->isValidClassName($class)) {
            throw new Exception("invalid_model_name", EQ_ERROR_UNKNOWN_OBJECT);
        }

        $entity = new Entity($class);
        $filename = $entity->getFullFilePath();

        if(!file_exists($filename)) {
            $parentEntity = $entity->getParent();
            if($parentEntity && file_exists($parentEntity->getFullFilePath())) {
                $class_name = $entity->getName();
                $namespace = $entity->getNamespace();
                $parent_class = $parentEntity->getFullName();
                $this->loadObjectClass($parent_class);

                if($parent_class::isAbstract()) {
                    throw new Exception("abstract_parent", EQ_ERROR_UNKNOWN_OBJECT);
                }

                $parent = '\\' . $parent_class;
                /*
                 * #security #security-risk-cwe-94
                 * Runtime subclass generation for virtual models.
                 * Every interpolated class and namespace identifier is validated as a PHP identifier before reaching eval().
                 */
                eval("namespace $namespace {
                    class $class_name extends $parent {
                        public static function getModelClass(): string {
                            return $parent::getModelClass();
                        }
                        public static function getModelScope(): ?string {
                            return $parent::getModelScope();
                        }
                        public static function getModelTable(): string {
                            return $parent::getModelTable();
                        }
                    }
                }");
            }
            else {
                throw new Exception("unknown_model", EQ_ERROR_UNKNOWN_OBJECT);
            }
        }
        else {
            // #todo - this should be tested in package-consistency controller
            $parts = explode('\\', $class);
            $class_name = array_pop($parts);
            $file_content = file_get_contents($filename);
            preg_match('/class(\s*)' . $class_name . '(.*)(\s*)\{/iU', $file_content, $matches);
            if(!isset($matches[1])) {
                throw new Exception("malformed class file for model '$class': class name do not match file name", EQ_ERROR_INVALID_CONFIG);
            }

            preg_match('/\bextends\b(.*)(\s*)\{/iU', $file_content, $matches);
            if(!isset($matches[1])) {
                throw new Exception("malformed class file for model '$class': parent class name not found in file", EQ_ERROR_INVALID_CONFIG);
            }

            if(!(include_once $filename)) {
                throw new Exception("unable to load '$filename' for model '$class': script inclusion failed", EQ_ERROR_UNKNOWN_OBJECT);
            }
        }

        if(!class_exists($class, false)) {
            throw new Exception("unknown model (check file syntax): '$class'", EQ_ERROR_UNKNOWN_OBJECT);
        }
    }

    /**
     * Returns a static instance for the specified object class (does not create a new object)
     *
     * @param   string       $class      The full name of the class with its namespace.
     * @throws  Exception
     * @return  Model        Returns a partial instance of the targeted class.
     */
    private function getStaticInstance($class) {
        if(!isset($this->models[$class])) {
            try {
                $this->loadObjectClass($class);

                if($class::isAbstract()) {
                    throw new Exception("abstract_model", EQ_ERROR_UNKNOWN_OBJECT);
                }

                $this->models[$class] = new $class();
            }
            catch(Exception $e) {
                if($e->getMessage() != "unknown_model") {
                    // #memo - method `getModel()`is registered as autoload handler, but an unknown_model Exception is not necessarily an error (for external dependencies)
                    trigger_error("ORM::" . $e->getMessage(), EQ_REPORT_ERROR);
                }
                throw new Exception("unknown_model", EQ_ERROR_UNKNOWN_OBJECT);
            }
        }
        return $this->models[$class];
    }

    /**
     * Gets the name of the table associated to the specified class (required to convert namespace notation).
     *
     * @param string $class The full name of the class, with its namespace.
     * @return mixed Returns one of:
     *  - string -> the name of the table related to the Class
     *  - integer -> an error code
     */
    public function getObjectTableName($class) {
        try {
            $this->loadObjectClass($class);

            if($class::isAbstract()) {
                return EQ_ERROR_UNKNOWN_OBJECT;
            }

            return $class::getModelTable();
        }
        catch(Exception $e) {
            return $e->getCode();
        }
    }

    /**
     * Returns the discriminator that structurally scopes ORM operations for a model.
     */
    private function getObjectModelScope(string $class): ?string {
        try {
            $this->loadObjectClass($class);
            return $class::getModelScope();
        }
        catch(Exception $e) {
            return null;
        }
    }

    /**
     * Gets the filename containing the class definition of a class,
     * without package name, but including namespace path (required to convert namespace notation).
     *
     * @param   string  $class  The full name of the entity with its namespace.
     * @return  string  The path of the file holding the class definition, relative to the `<package>/class/` folder
     */
    public static function getObjectClassFile($class) {
        $parts = explode('\\', $class);
        array_shift($parts);
        return implode('/', $parts).'.class.php';
    }

    /**
     * Retrieve the root parent class of a class.
     * If there are several levels of inheritance, the method loops up to the first concrete class using the same model table.
     * Abstract parents are never selected as storage roots.
     * This storage root is independent from the discriminator returned by `getModelScope()`.
     *
     * @param   string  $class   The full name of the entity with its namespace.
     * @return  string           The full name of the class defining the storage root.
     */
    public static function getObjectRootClass($class) {
        $entity = $class;

        if(!class_exists($entity) || !method_exists($entity, 'getModelTable')) {
            return $entity;
        }

        $table = $entity::getModelTable();

        while($parent = get_parent_class($entity)) {
            if($parent === Model::class
            || !method_exists($parent, 'getModelTable')
            || $parent::isAbstract()
            || $parent::getModelTable() !== $table) {
                break;
            }

            $entity = $parent;
        }

        return $entity;
    }

    /**
     * Retrieve the root parent class of a class.
     * If there are several level of inheritance, the method loops up until the first class that inherits from the Model interface (`equal\orm\Model`).
     *
     * @param   string  $class   The full name of the entity with its namespace.
     * @return  array   Returns an array containing the list of all the classes the given class inherits from (order is not guaranteed).
     */
    public static function getObjectParentsClasses($class) {
        $classes = [];
        $entity = $class;
        while(true) {
            $parent = get_parent_class($entity);
            if(!$parent || $parent == 'equal\orm\Model') {
                break;
            }
            $classes[] = $parent;
            $entity = $parent;
        }
        return $classes;
    }

    /**
     * Retrieve the package in which is defined the class of an object (required to convert namespace notation).
     *
     * @param   string  $class   The full name of the entity with its namespace.
     * @return  string
     */
    public static function getObjectPackage($class) {
        $parts = explode('\\', $class);
        return array_shift($parts);
    }

    /**
     * Retrieve the complete schema of an object (including special fields).
     *  note: this method is not set as static since we need to load class file in order to retrieve the schema
     * (and this is only done in the getStaticInstance method)
     *
     * @param   string  $class   The full name of the entity with its namespace.
     * @return  array|integer|mixed
     */
    public function getObjectSchema($class) {
        try {
            $object = $this->getStaticInstance($class);
            return $object->getSchema();
        }
        catch(Exception $e) {
            return $e->getCode();
        }
    }


    /**
     * Check if a getRoles() method is defined on the targeted class.
     * Methods from ancestors classes are not taken in account.
     *
     * @param   string  $class   The full name of the entity with its namespace.
     * @return array|boolean Returns either and associative array mapping roles with their descriptors. In case no getRoles() method is defined, returns false.
     */
    public function hasObjectRoles($class) {
        if(method_exists($class, 'getRoles')) {

            $reflectionClass = new \ReflectionClass($class);
            return ($reflectionClass->getMethod('getRoles')->class == $class);
        }
        return false;
    }

    /**
     * #todo - deprecate : use Field class instead.
     * @deprecated
     */
    public function getFinalType($object_class, $field) {
        $schema = $this->getObjectSchema($object_class);

        while($field && isset($schema[$field]) && isset($schema[$field]['type']) && $schema[$field]['type'] == 'alias') {
            $field = $schema[$field]['alias'];
        }

        if(!$field || !isset($schema[$field]) || !isset($schema[$field]['type'])) {
            return null;
        }

        $type = $schema[$field]['type'];

        if(isset($schema[$field]['result_type'])) {
            $type = $schema[$field]['result_type'];
        }

        return $type;
    }

    /**
    * Checks if all the given attributes are defined in the specified schema for the given field.
    *
    * @param  array     $check_array
    * @param  array     $schema
    * @param  string    $field
    * @return bool      Returns true if all attributes in $check_array actually exist in the given schema.
    */
    public static function checkFieldAttributes($check_array, $schema, $field) {
        if (empty($schema) || !isset($schema[$field]) || !isset($schema[$field]['type'])) {
            throw new Exception("empty schema or unknown field name '$field'", EQ_ERROR_UNKNOWN_OBJECT);
        }
        $required_attributes = $check_array[$schema[$field]['type']];
        $map_attributes = $schema[$field];
        $attributes = array_keys($map_attributes);
        foreach($required_attributes as $rule) {
            if(is_array($rule)) {
                if(count(array_intersect($attributes, $rule)) <= 0) {
                    return false;
                }
            }
            else {
                if(!isset($map_attributes[$rule])) {
                    return false;
                }
            }
        }
        return true;
    }


    /**
     * Sanitize a value provided as `$ids`: a list of object identifiers.
     * Return an array of valid identifiers (positive integers).
     *
     * @param   $ids
     */
    private function sanitizeIdentifiers($ids) {
        // sanitize $ids
        if(!is_array($ids)) {
            $ids = (array) $ids;
        }
        // ensure ids are positive integer values
        foreach($ids as $i => $id) {
            $sanitized_id = intval($id);
            if(!is_numeric($id) || $sanitized_id <= 0) {
                unset($ids[$i]);
                continue;
            }
            $ids[$i] = $sanitized_id;
        }
        // remove duplicate ids, if any
        $ids = array_unique($ids);
        return $ids;
    }

    /**
     * Filter given identifiers and return only valid ones (whatever the status of the objects).
     * Ids that do not match an object in the database are removed from the list (Ids of soft-deleted object are considered valid).
     *
     * @param   $class
     * @param   $ids
     */
    public function filterExistingIdentifiers($class, $ids) {
        $ids = $this->sanitizeIdentifiers($ids);

        if(empty($ids)) {
            return [];
        }
        try {
            // get DB handler (init DB connection if necessary)
            $db = $this->getDbHandler();
            $map_valid_ids = [];
            $model_scope = $this->getObjectModelScope($class);
            $domain = is_null($model_scope) ? [] : [[['model', '=', $model_scope]]];
            // get all records at once
            $result = $db->getRecords($this->getObjectTableName($class), 'id', $ids, $domain);
            // store all found ids in an array
            while($row = $db->fetchArray($result)) {
                $map_valid_ids[(int) $row['id']] = true;
            }
            $ids = array_filter($ids, fn($id) => isset($map_valid_ids[$id]));
        }
        catch(\Exception $e) {
            // Fail closed: an unresolved scope must never make unverified ids valid.
            $ids = [];
        }
        return $ids;
    }

    /**
     * Returns the language partition in which a field is stored in the ORM cache.
     *
     * Multilang fields use the language requested by the caller. All other
     * fields are language-independent and are always stored under DEFAULT_LANG,
     * even when the surrounding ORM operation uses another language.
     *
     * This method only selects a cache partition. It deliberately does not
     * resolve a fallback value; callers that need the effective readable value
     * must use getCachedValue().
     */
    private function getCacheLang($lang, $multilang=false) {
        return $multilang ? $lang : constant('DEFAULT_LANG');
    }

    /**
     * Returns the effective readable value of a field from the ORM cache.
     *
     * The primary cache partition is selected with getCacheLang(): the requested
     * language for multilang fields, and DEFAULT_LANG for all other fields.
     *
     * For a multilang field requested in a non-default language, a missing or
     * null localized value falls back to the value cached under DEFAULT_LANG.
     * Other false-like values, including an empty string, zero, and false, are
     * explicit values and are returned without fallback.
     *
     * The fallback is read-only: this method neither loads data nor copies the
     * default value into the requested language partition.
     *
     * This prevents a fallback from being mistaken for, or later persisted as, a translation.
     */
    private function getCachedValue($table_name, $oid, $field, $lang, $multilang=false) {
        $default_lang = constant('DEFAULT_LANG');
        $target_lang = $this->getCacheLang($lang, $multilang);
        $value = $this->cache[$table_name][$oid][$target_lang][$field] ?? null;

        if($multilang && $lang !== $default_lang && is_null($value)) {
            $value = $this->cache[$table_name][$oid][$default_lang][$field] ?? null;
        }

        return $value;
    }

    /**
     * Load given fields from specified class into the cache
     *
     * @return void
     * @throws Exception
     */
    private function load($class, $ids, $fields, $lang) {
        // get the object instance
        $object = $this->getStaticInstance($class);
        // get the complete schema of the object (including special fields)
        $schema = $object->getSchema();
        // retrieve the name of the DB table associated to the class
        $table_name = $this->getObjectTableName($class);
        // make sure that there are not fields repetition
        $fields = array_unique($fields);

        try {
            // get DB handler (init DB connection if necessary)
            $db = $this->getDbHandler();

            // array holding functions to load each type of fields
            $load_fields = [
                // 'alias'
                'alias'        =>    function($om, $ids, $fields) {
                    // nothing to do : this type is handled in read methods
                },
                // 'multilang' is a particular case of simple field (or stored computed field)
                'multilang'    =>    function($om, $ids, $fields) use ($class, $table_name, $lang) {
                    $final_class = self::getObjectRootClass($class);

                    $result = $om->db->getRecords(
                        (array) 'core_translation',
                        ['object_id', 'object_field', 'value'],
                        $ids,
                        [
                            [
                                ['language', '=', $lang],
                                ['object_class', '=', $final_class],
                                ['object_field', 'in', $fields]
                            ]
                        ],
                        'object_id');
                    /** @var \equal\data\adapt\DataAdapterProvider */
                    $dap = $this->container->get('adapt');
                    /** @var \equal\data\adapt\DataAdapter */
                    $adapter = $dap->get('sql');
                    // fill in the internal buffer with returned rows (translation is stored in the 'value' column)
                    while($row = $om->db->fetchArray($result)) {
                        $oid = $row['object_id'];
                        $field = $row['object_field'];
                        // do some pre-treatment if necessary (this step is symmetrical to the one in store method)
                        $value = $adapter->adaptIn($row['value'], 'binary');
                        // update the internal buffer with fetched value
                        $om->cache[$table_name][$oid][$lang][$field] = $value;
                    }
                    // force assignment to null if no result was returned by the SQL query
                    foreach($ids as $oid) {
                        foreach($fields as $field) {
                            if(!isset($om->cache[$table_name][$oid][$lang][$field])) {
                                $om->cache[$table_name][$oid][$lang][$field] = null;
                            }
                        }
                    }
                },
                'simple'    =>    function($om, $ids, $fields) use ($schema, $table_name) {
                    // #memo - this handler is for non-multilang fields
                    $lang = constant('DEFAULT_LANG');
                    /** @var \equal\data\adapt\DataAdapterProvider */
                    $dap = $this->container->get('adapt');
                    /** @var \equal\data\adapt\DataAdapter */
                    $adapter = $dap->get('sql');
                    // make sure to load the 'id' field (we need it to map fetched values to their object)
                    $fields[] = 'id';
                    // get all records at once
                    $result = $om->db->getRecords([$table_name], $fields, $ids);

                    // treat sql result in the same order than the ids list
                    while($row = $om->db->fetchArray($result)) {
                        // retrieve the id of the object associated with current record
                        $oid = $row['id'];
                        foreach($row as $field => $value) {
                            // do some pre-treatment if necessary (this step is symmetrical to the one in store method)
                            if(!is_null($value)) {
                                $f = new Field($schema[$field], $field);
                                $value = $adapter->adaptIn($value, $f->getUsage());
                            }
                            // #memo - given list of ids might contain fields already loaded - !!do not overwrite cache
                            if(!isset($om->cache[$table_name][$oid][$lang][$field])) {
                                // update the internal buffer with fetched value
                                $om->cache[$table_name][$oid][$lang][$field] = $value;
                            }
                        }
                    }
                },
                'binary'    =>    function($om, $ids, $fields) use ($table_name) {
                    // #memo - this handler is for binary fields when FILE_STORAGE_MODE is set to 'FS'
                    $lang = constant('DEFAULT_LANG');
                    foreach($fields as $field) {
                        foreach($ids as $oid) {
                            $value = null;
                            // retrieve unique name  `package/class/field/oid.lang`
                            $path = realpath(EQ_BASEDIR) . '/bin/' . sprintf("%s/%s", str_replace('_', '/', $table_name), $field);
                            $filename = $path . '/' . FSManipulator::getSegmentedPath(sprintf("%011d", $oid)) . '.' . $lang;
                            if(file_exists($filename)) {
                                $value = @file_get_contents($filename);
                                if($value === false) {
                                    throw new \Exception('cannot_read_file', EQ_ERROR_INVALID_CONFIG);
                                }
                            }
                            // update the internal buffer with fetched value
                            $om->cache[$table_name][$oid][$lang][$field] = $value;
                        }
                    }
                },
                'one2many'    =>    function($om, $ids, $fields) use ($schema, $class, $table_name) {
                    // #memo - this handler is for non-multilang fields
                    $lang = constant('DEFAULT_LANG');
                    foreach($fields as $field) {
                        if(!ObjectManager::checkFieldAttributes(self::$mandatory_attributes, $schema, $field)) {
                            trigger_error("ORM::missing at least one mandatory attribute for field `$field` of class `$class`", EQ_REPORT_WARNING);
                            // throw new Exception("missing at least one mandatory attribute for field '$field' of class '$class'", EQ_ERROR_INVALID_PARAM);
                        }
                        // #todo - we should check that order field exists in targeted entity
                        $order = (isset($schema[$field]['order'])) ? $schema[$field]['order'] : 'id';
                        $sort = (isset($schema[$field]['sort'])) ? $schema[$field]['sort'] : 'asc';

                        $domain = new Domain([
                                ['state', '=', 'instance'],
                                ['deleted', '=', '0']
                            ]);

                        $foreign_class = $schema[$field]['foreign_object'];
                        $model_scope = $om->getObjectModelScope($foreign_class);
                        if(!is_null($model_scope)) {
                            $domain->addCondition(new DomainCondition('model', '=', $model_scope));
                        }

                        if(isset($schema[$field]['foreign_field'])) {
                            $domain->addCondition(new DomainCondition($schema[$field]['foreign_field'], 'in', $ids));
                        }

                        // #todo : handle alias fields (require subsequent schema)
                        // merge domain with additional domain clauses, if any
                        if(isset($schema[$field]['domain'])) {
                            $domain->merge(new Domain($schema[$field]['domain']));
                        }
                        // #todo - add support for sorting on m2o fields (for now user needs to use usort)
                        // #todo - this is invalid, check should point to the target schema (foreign_object)
                        /*
                        if($schema[$order]['type'] == 'many2one' || (isset($schema[$order]['result_type']) && $schema[$order]['result_type'] == 'many2one') ) {
                            $order = 'id';
                        }
                        */
                        // obtain the ids by searching inside the foreign object's table
                        $result = $om->db->getRecords(
                                $om->getObjectTableName($schema[$field]['foreign_object']),
                                ['id', $schema[$field]['foreign_field'] ?? 'id', $order],
                                null,
                                $domain->toArray(),
                                'id',
                                [$order => $sort]
                            );
                        $items = [];
                        while($row = $om->db->fetchArray($result)) {
                            if(isset($schema[$field]['foreign_field'])) {
                                $id = $row[$schema[$field]['foreign_field']];
                                $items[$id][] = (int) $row['id'];
                            }
                            else {
                                $items[0][] = (int) $row['id'];
                            }
                        }
                        foreach($ids as $id) {
                            if(isset($schema[$field]['foreign_field'])) {
                                $om->cache[$table_name][$id][$lang][$field] = $items[$id] ?? [];
                            }
                            else {
                                $om->cache[$table_name][$id][$lang][$field] = $items[0] ?? [];
                            }
                        }
                    }
                },
                'many2many'    =>    function($om, $ids, $fields) use ($schema, $class, $table_name) {
                    // #memo - this handler is for non-multilang fields
                    $lang = constant('DEFAULT_LANG');
                    /*
                     * #todo - Apply the field-level domain when loading many2many relations.
                     * Keep all reads batched and filter the relation lists in memory:
                     *
                     * foreach($fields as $field) {
                     *     $field_domain = $schema[$field]['domain'] ?? [];
                     *     $foreign_fields = extract condition operands from $field_domain;
                     *     $local_fields = extract fields referenced as `object.*` from $field_domain;
                     *     $local_objects = $om->read($class, $ids, $local_fields, $lang);
                     *     $related_ids_by_local = load relation-table IDs for all $ids;
                     *     $foreign_ids = unique IDs from all $related_ids_by_local lists;
                     *     $foreign_objects = $om->read($foreign_class, $foreign_ids, $foreign_fields, $lang);
                     *
                     *     foreach($related_ids_by_local as $local_id => $foreign_ids) {
                     *         $domain = (new Domain($field_domain))->parse($local_objects[$local_id]);
                     *         $related_ids_by_local[$local_id] = filter $foreign_ids by evaluating
                     *             $domain against the matching object in $foreign_objects;
                     *     }
                     *
                     *     store the filtered lists in the ORM cache;
                     * }
                     *
                     * Domain::evaluate() must fail closed when a required field is missing and
                     * support the same operators as ORM search before it is used for this filtering.
                     */
                    foreach($fields as $field) {
                        if(!ObjectManager::checkFieldAttributes(self::$mandatory_attributes, $schema, $field)) {
                            trigger_error("ORM::missing at least one mandatory attribute for field `$field` of class `$class`", EQ_REPORT_WARNING);
                            // throw new Exception("missing at least one mandatory attribute for field '$field' of class '$class'", EQ_ERROR_INVALID_PARAM);
                        }
                        // obtain the ids by searching inside relation table
                        $result = $om->db->getRecords(
                            array('t0' => $om->getObjectTableName($schema[$field]['foreign_object']), 't1' => $schema[$field]['rel_table']),
                            array('t1.'.$schema[$field]['rel_foreign_key'], 't1.'.$schema[$field]['rel_local_key']),
                            null,
                            [
                                [
                                    // #memo - right field needs to be escaped because there is no way for dbManipulator to guess it is not a value
                                    array('t0.id', '=', "`t1`.`{$schema[$field]['rel_foreign_key']}`"),
                                    array('t1.'.$schema[$field]['rel_local_key'], 'in', $ids),
                                    array('t0.state', '=', 'instance'),
                                    array('t0.deleted', '=', '0'),
                                ]
                            ],
                            't0.id'
                        );
                        $lists = [];
                        while($row = $om->db->fetchArray($result)) {
                            $oid = $row[$schema[$field]['rel_local_key']];
                            $lists[$oid][] = (int) $row[$schema[$field]['rel_foreign_key']];
                        }
                        foreach($ids as $oid) {
                            $om->cache[$table_name][$oid][$lang][$field] = (isset($lists[$oid])) ? $lists[$oid] : [];
                        }
                    }
                },
                'computed'    =>    function($om, $ids, $fields, $target_lang) use ($schema, $class, $table_name) {
                    foreach($fields as $field) {
                        if(!ObjectManager::checkFieldAttributes(self::$mandatory_attributes, $schema, $field)) {
                            trigger_error("ORM::missing at least one mandatory attribute for field `$field` of class `$class`", EQ_REPORT_WARNING);
                            // throw new Exception("missing at least one mandatory attribute for field '$field' of class '$class'", EQ_ERROR_INVALID_PARAM);
                        }

                        if(isset($schema[$field]['function'])) {
                            trigger_error("ORM::computing 'function' {$schema[$field]['function']} for '$field' of class '$class'", EQ_REPORT_INFO);
                            $res = $this->callonce($class, $schema[$field]['function'], $ids, [], $target_lang);
                            trigger_error("ORM::computed 'function' {$schema[$field]['function']} for '$field' of class '$class', result: ".serialize($res), EQ_REPORT_INFO);
                            if($res > 0) {
                                foreach($ids as $oid) {
                                    if(isset($res[$oid])) {
                                        $value = $res[$oid];
                                    }
                                    else {
                                        $value = null;
                                    }
                                    $om->cache[$table_name][$oid][$target_lang][$field] = $value;
                                }
                            }
                        }
                        elseif(isset($schema[$field]['relation']) && is_array($schema[$field]['relation'])) {
                            try {
                                trigger_error("ORM::computing 'relation' for '$field' of class '$class'", EQ_REPORT_INFO);
                                $res = $class::ids($ids)->read($schema[$field]['relation'], $target_lang)->get(true);
                                trigger_error("ORM::computing 'relation' for '$field' of class '$class', result: ".serialize($res), EQ_REPORT_INFO);
                                foreach($res as $elem) {
                                    $id = $elem['id'];
                                    $relation = $schema[$field]['relation'];
                                    while(is_array($relation)) {
                                        $target = array_key_first($relation);
                                        if(is_numeric($target)) {
                                            $om->cache[$table_name][$id][$target_lang][$field] = $elem[$relation[$target]] ?? null;
                                            break;
                                        }
                                        else {
                                            $elem = $elem[$target] ?? null;
                                            $relation = isset($relation[$target]) ? (array) $relation[$target] : null;
                                        }
                                    }
                                }
                            }
                            catch(Exception $e) {
                                trigger_error('ORM::unable to retrieve targeted relational field: '.$e->getMessage(), EQ_REPORT_ERROR);
                            }

                        }

                    }
                }
            ];

            if(!isset($this->cache[$table_name])) {
                $this->cache[$table_name] = [];
            }

            // build an associative array ordering given fields by their type
            $fields_lists = [];
            // remember computed fields having store attribute set (we need this as $type will hold the $schema['result_type'] value)
            $stored_fields = [];

            // 1) retrieve fields types
            foreach($fields as $key => $field) {
                // retrieve field type
                $type = $schema[$field]['type'];
                // computed fields are handled following their resulting type
                if( ($type == 'computed')
                    && isset($schema[$field]['store'])
                    && $schema[$field]['store']
                ) {
                    $type = $schema[$field]['result_type'];
                    $stored_fields[] = $field;
                }
                // make a distinction between simple and complex fields (all simple fields are treated the same way)
                if(in_array($type, self::$simple_types)) {
                    if($type === 'binary' && constant('FILE_STORAGE_MODE') == 'FS') {
                        $fields_lists['binary'][] = $field;
                    }
                    else {
                        // note: only simple fields can have the multilang attribute set (this includes computed fields having a simple type as result)
                        if($lang != constant('DEFAULT_LANG') && ($schema[$field]['multilang'] ?? false)) {
                            $fields_lists['multilang'][] = $field;
                        }
                        // note: if $lang differs from DEFAULT_LANG and field is not set as multilang, no change will be stored for that field
                        else {
                            $fields_lists['simple'][] = $field;
                        }
                    }
                }
                else {
                    $fields_lists[$type][] = $field;
                }
            }

            // 2) load fields values, grouping fields by type
            foreach($fields_lists as $type => $list) {
                if(isset($load_fields[$type])) {
                    if($type === 'computed') {
                        foreach($list as $field) {
                            $target_lang = $this->getCacheLang($lang, $schema[$field]['multilang'] ?? false);
                            $load_fields[$type]($this, $ids, array($field), $target_lang);
                        }
                    }
                    else {
                        $load_fields[$type]($this, $ids, $list);
                    }
                }
            }

            // 3) check if some computed fields were not set in database
            foreach($stored_fields as $field) {
                // for each computed field, build an array holding ids of incomplete objects
                $target_lang = $this->getCacheLang($lang, $schema[$field]['multilang'] ?? false);

                // #memo - is_null() is favoured over empty() since an empty value could be the result of a calculation
                $missing_ids = array_filter($ids, fn($id) => !isset($this->cache[$table_name][$id][$target_lang][$field]) || is_null($this->cache[$table_name][$id][$target_lang][$field]));

                if(count($missing_ids)) {
                    // compute field for incomplete objects
                    $load_fields['computed']($this, $missing_ids, array($field), $target_lang);
                    try {
                        // store newly computed fields to database (fields with 'store' attribute set to true)
                        $computed_ids = array_filter($missing_ids, fn($id) => isset($this->cache[$table_name][$id][$target_lang][$field]));
                        if(!empty($computed_ids)) {
                            $this->store($class, $computed_ids, array($field), $target_lang);
                        }
                    }
                    catch(Exception $e) {
                        trigger_error('ORM::unable to store computed field: '.$e->getMessage(), EQ_REPORT_ERROR);
                    }
                }
            }

            // 4) load DEFAULT_LANG values required as fallbacks, without copying
            // them into the cache of the requested language
            $default_lang = constant('DEFAULT_LANG');
            if($lang !== $default_lang) {
                foreach($fields as $field) {
                    if(!($schema[$field]['multilang'] ?? false)) {
                        continue;
                    }

                    $fallback_ids = array_filter($ids, function($id) use ($table_name, $field, $lang, $default_lang) {
                        $value = $this->cache[$table_name][$id][$lang][$field] ?? null;
                        $default_values = $this->cache[$table_name][$id][$default_lang] ?? [];
                        return is_null($value) && !array_key_exists($field, $default_values);
                    });

                    if(count($fallback_ids)) {
                        $this->load($class, $fallback_ids, [$field], $default_lang);
                    }
                }
            }

        }
        catch(Exception $e) {
            trigger_error("ORM::".$e->getMessage(), EQ_REPORT_ERROR);
            $this->last_error = $e->getMessage();
            throw new Exception('unable to load object fields', $e->getCode());
        }
    }

    /**
     * Stores specified fields of selected objects into database.
     *
     * @param string $class     Class name of the objects to be stored.
     * @param array  $ids       List of identifiers of the objects to store.
     * @param array  $fields    List of fields names to store (values are read from `$cache`).
     * @param string $lang      Lang id (2 chars) in which to store multilang fields.
     */
    private function store($class, $ids, $fields, $lang) {
        /** @var \equal\data\adapt\DataAdapterProvider */
        $dap = $this->container->get('adapt');
        /** @var \equal\data\adapt\DataAdapter */
        $adapter = $dap->get('sql');
        /** @var \equal\auth\AuthenticationManager */
        $auth = $this->container->get('auth');

        // get the object instance
        $object = $this->getStaticInstance($class);
        // get the complete schema of the object (including special fields)
        $schema = $object->getSchema();
        // retrieve the name of the DB table associated to the class
        $table_name = $this->getObjectTableName($class);

        try {
            // get DB handler (init DB connection if necessary)
            $db = $this->getDbHandler();
            // array holding functions to store each type of fields
            $store_fields = array(
            // 'multilang' is a particular case of simple field
            'multilang'    =>    function($om, $ids, $fields) use ($adapter, $auth, $class, $table_name, $lang) {
                $final_class = self::getObjectRootClass($class);

                $om->db->deleteRecords(
                    'core_translation',
                    $ids,
                    [
                        [
                            ['language', '=', $lang],
                            ['object_class', '=', $final_class],
                            ['object_field', 'in', $fields]
                        ]
                    ],
                    'object_id'
                );

                $user_id = $auth->userId() ?: EQ_ROOT_USER_ID;
                $now = $adapter->adaptOut(time(), 'datetime');

                $values_array = [];
                foreach($ids as $oid) {
                    foreach($fields as $field) {
                        $values_array[] = [
                            $lang,
                            $final_class,
                            $field,
                            $oid,
                            $adapter->adaptOut($om->cache[$table_name][$oid][$lang][$field], 'binary'),
                            // creator
                            $user_id,
                            // created
                            $now,
                            // modifier
                            $user_id,
                            // modified
                            $now,
                            // state
                            'instance',
                            // deleted
                            $adapter->adaptOut(false, 'boolean')
                        ];
                    }
                }
                $om->db->addRecords('core_translation', [
                            'language',
                            'object_class',
                            'object_field',
                            'object_id',
                            'value',
                            'creator',
                            'created',
                            'modifier',
                            'modified',
                            'state',
                            'deleted'
                        ],
                        $values_array
                    );
            },
            'simple'    =>    function($om, $ids, $fields) use ($adapter, $schema, $class, $table_name) {
                // #memo - this handler is for non-multilang fields
                $lang = constant('DEFAULT_LANG');
                foreach($ids as $oid) {
                    $fields_values = [];
                    foreach($fields as $field) {
                        $value = (isset($om->cache[$table_name][$oid][$lang][$field])) ? $om->cache[$table_name][$oid][$lang][$field] : null;
                        // adapt values except for null of computed fields (marked as to be re-computed)
                        if(!is_null($value) || $schema[$field]['type'] != 'computed') {
                            $f = new Field($schema[$field], $field);
                            // adapt value to SQL
                            $value = $adapter->adaptOut($value, $f->getUsage());
                        }
                        $fields_values[$field] = $value;
                    }
                    $om->db->setRecords($om->getObjectTableName($class), array($oid), $fields_values);
                }
            },
            'binary'    =>    function($om, $ids, $fields) use ($table_name) {
                // #memo - this handler is for binary fields when FILE_STORAGE_MODE is set to 'FS'
                $lang = constant('DEFAULT_LANG');
                foreach($ids as $oid) {
                    foreach($fields as $field) {
                        $value = $om->cache[$table_name][$oid][$lang][$field];
                        // retrieve unique name  `package/class/field/oid.lang`
                        $path = realpath(EQ_BASEDIR) . '/bin/' . sprintf("%s/%s", str_replace('_', '/', $table_name), $field);
                        $filename = $path . '/' . FSManipulator::getSegmentedPath(sprintf("%011d", $oid)) . '.' . $lang;
                        try {
                            FSManipulator::assertPath($filename);
                        }
                        catch(\Exception $e) {
                            throw new \Exception($e->getMessage(), EQ_ERROR_INVALID_CONFIG);
                        }
                        // store: existing files are overwritten or removes (if value is null)
                        if(is_null($value)) {
                            if(file_exists($filename)) {
                                unlink($filename);
                            }
                        }
                        else {
                            file_put_contents($filename, $value);
                        }
                    }
                }
            },
            'one2many'     =>    function($om, $ids, $fields) use ($schema, $class, $table_name) {
                // #memo - this handler is for non-multilang fields
                $lang = constant('DEFAULT_LANG');
                foreach($ids as $oid) {
                    foreach($fields as $field) {
                        $value = $om->cache[$table_name][$oid][$lang][$field];
                        if(!is_array($value)) {
                            if(is_numeric($value)) {
                                $value = (array) intval($value);
                            }
                            else {
                                trigger_error("ORM::wrong value for field '$field' of class '$class', should be an array", EQ_REPORT_ERROR);
                                continue;
                            }
                        }
                        $ids_to_remove = array();
                        $ids_to_add = array();
                        foreach($value as $id) {
                            if(!is_numeric($id)) {
                                continue;
                            }
                            $id = intval($id);
                            if($id < 0) {
                                $ids_to_remove[] = abs($id);
                            }
                            elseif($id > 0) {
                                $ids_to_add[] = $id;
                            }
                        }
                        // ignore invalid descriptors (this could be legitimate in some specific/complex relationship cases)
                        if(isset($schema[$field]['foreign_object'])) {
                            $foreign_table = $om->getObjectTableName($schema[$field]['foreign_object']);
                            // remove relation
                            if(count($ids_to_remove)) {
                                if(isset($schema[$field]['ondetach'])) {
                                    $call_res = $this->callonce($class, $schema[$field]['ondetach'], $ids, $ids_to_remove, $lang);
                                    // for unknown method, check special keywords 'delete' and 'null'
                                    if($call_res < 0) {
                                        switch($schema[$field]['ondetach']) {
                                            case 'delete':
                                                $this->delete($schema[$field]['foreign_object'], $ids_to_remove, true);
                                                break;
                                            case 'null':
                                            default:
                                                $om->db->setRecords($foreign_table, $ids_to_remove, [ $schema[$field]['foreign_field'] => null ] );
                                                break;
                                        }
                                    }
                                }
                                else {
                                    // remove relation by setting pointing id to 0
                                    $om->db->setRecords($foreign_table, $ids_to_remove, [$schema[$field]['foreign_field'] => null]);
                                }
                            }
                            // add relation by setting the pointing id (overwrite previous value if any)
                            if(count($ids_to_add)) {
                                $om->db->setRecords($foreign_table, $ids_to_add, [$schema[$field]['foreign_field'] => $oid]);
                            }
                        }
                        // invalidate cache (field partially loaded)
                        unset($om->cache[$table_name][$oid][$lang][$field]);
                    }
                }
            },
            'many2many' =>    function($om, $ids, $fields) use ($schema, $class, $table_name) {
                // #memo - this handler is for non-multilang fields
                $lang = constant('DEFAULT_LANG');
                foreach($ids as $oid) {
                    foreach($fields as $field) {
                        $rel_ids = $om->cache[$table_name][$oid][$lang][$field];
                        if(!is_array($rel_ids)) {
                            if(is_numeric($rel_ids)) {
                                $rel_ids = [intval($rel_ids)];
                            }
                            else {
                                trigger_error("ORM::wrong value for field '$field' of class '$class', should be an array", EQ_REPORT_ERROR);
                                continue;
                            }
                        }
                        $values = [];
                        if(count($rel_ids)) {
                            foreach($rel_ids as $index => $id) {
                                $id = intval($id);
                                // ignore ids to remove
                                if($id > 0) {
                                    $values[] = [$oid, $id];
                                }
                                $rel_ids[$index] = abs($id);
                            }
                            // delete all targeted relations
                            $om->db->deleteRecords(
                                $schema[$field]['rel_table'],
                                (array) $oid,
                                [
                                    [
                                        [$schema[$field]['rel_foreign_key'], 'in', $rel_ids]
                                    ]
                                ],
                                $schema[$field]['rel_local_key']
                            );
                        }
                        // re-create only relations with positive id as value
                        if(count($values)) {
                            $om->db->addRecords(
                                $schema[$field]['rel_table'],
                                [
                                    $schema[$field]['rel_local_key'],
                                    $schema[$field]['rel_foreign_key']
                                ],
                                $values
                            );
                        }
                        // invalidate cache (field partially loaded)
                        unset($om->cache[$table_name][$oid][$lang][$field]);
                    }
                }
            },
            'computed' =>    function($om, $ids, $fields) {
                // nothing to store for computed fields (ending up here means that the 'store' attribute is not set)
            },
            'alias' =>       function($om, $ids, $fields) {
                // nothing to store for virtual fields
            });

            // build an associative array ordering given fields by their type
            $fields_lists = [];

            // 1) retrieve fields types
            foreach($fields as $field) {
                // retrieve field type
                $type = $schema[$field]['type'];
                // stored computed fields are handled following their resulting type
                if( ($type == 'computed')
                    && isset($schema[$field]['store'])
                    && $schema[$field]['store']
                ) {
                    $type = $schema[$field]['result_type'];
                }
                // make a distinction between simple and complex fields (all simple fields are treated the same way)
                if(in_array($type, self::$simple_types)) {
                    if($type === 'binary' && constant('FILE_STORAGE_MODE') == 'FS') {
                        $fields_lists['binary'][] = $field;
                    }
                    else {
                        // note: only simple fields can have the multilang attribute set (this includes computed fields having a simple type as result)
                        if($lang != constant('DEFAULT_LANG') && isset($schema[$field]['multilang']) && $schema[$field]['multilang']) {
                            $fields_lists['multilang'][] = $field;
                        }
                        // note: if $lang differs from DEFAULT_LANG and field is not set as multilang, no change will be stored for that field
                        else {
                            $fields_lists['simple'][] = $field;
                        }
                    }
                }
                else {
                    $fields_lists[$type][] = $field;
                }
            }
            // 2) store fields according to their types
            foreach($fields_lists as $type => $list) {
                $store_fields[$type]($this, $ids, $list);
            }

        }
        catch(Exception $e) {
            trigger_error("ORM::".$e->getMessage(), EQ_REPORT_ERROR);
            $this->last_error = $e->getMessage();
            throw new Exception('unable to store object fields', $e->getCode());
        }
    }


    /**
     * Invoke a callback from an object Class.
     * By default, objects callback signature is `methodName($orm: object, $ids: array, $lang: string)`. Arguments can be adapted in the $signature parameter.
     * This method can lead to recursion: class member `object_methods` is used to prevent inner loop within a same cycle (sub-calls from callbacks invoked in a create, read, update, delete).
     *
     * These parameters are automatically injected if present in called method signature: `ids`, `values`, `lang`, `self`
     *  + service providers : `orm`, `report`, `auth`, `access`, `context`, `validate`, `adapt`, `route`, `log`, `cron`, `dispatch`, `db`
     *
     * @param   string    $class
     * @param   string    $method
     * @param   int[]     $ids
     * @param   array     $values
     * @param   array     $signature        (deprecated) List of parameters to relay to target method (required if differing from default).
     *
     * @return  mixed                       Returns the result of the called method (defaults to empty array), or error code (negative int) if something went wrong.
     */
    public function callonce($class, $method, $ids=[], $values=[], $lang=null, $signature=['ids', 'values', 'lang']) {
        trigger_error("ORM::calling orm\ObjectManager::callonce {$class}::{$method}", EQ_REPORT_DEBUG);

        // stack current state of object_methods map (current state is restored at the end of the method)
        $object_methods_state = $this->object_methods;

        $result = [];

        $lang = ($lang) ? $lang : constant('DEFAULT_LANG');
        $called_class = $class;
        $called_method = $method;

        $parts = explode('::', $method);
        $count = count($parts);

        if( $count < 1 || $count > 2 ) {
            trigger_error("ORM::invalid args ($method, $class)", EQ_REPORT_WARNING);
            return EQ_ERROR_INVALID_PARAM;
        }

        if( $count == 2 ) {
            $called_class = $parts[0];
            $called_method = $parts[1];
        }

        // init call stack
        if(!isset($this->object_methods[$called_class][$called_method])) {
            $this->object_methods[$called_class][$called_method] = [];
        }

        // prevent inner loops (several calls to same handler with identical ids) during the cycle (subsequent `callonce()` calls)
        $processed_ids = $this->object_methods[$called_class][$called_method];
        $unprocessed_ids = array_diff((array) $ids, $processed_ids);
        $this->object_methods[$called_class][$called_method] = array_merge($processed_ids, $unprocessed_ids);

        try {
            $reflectionMethod = new \ReflectionMethod($called_class, $called_method);
            $methodParams = $reflectionMethod->getParameters();
        }
        catch(\Exception $e) {
            trigger_error("ORM::ignoring non-resolved method '$method' for class '$class'", EQ_REPORT_DEBUG);
            return EQ_ERROR_UNKNOWN;
        }

        $args = [];
        foreach($methodParams as $methodParam) {
            $param = $methodParam->getName();
            if(in_array($param, ['om', 'orm'])) {
                $args[] = $this;
            }
            elseif(in_array($param, [
                    'report',
                    'auth',
                    'access',
                    'context',
                    'validate',
                    'adapt',
                    'route',
                    'log',
                    'cron',
                    'dispatch',
                    'db'])) {
                $args[] = $this->container->get($param);
            }
            elseif(in_array($param, ['ids', 'oids'])) {
                $args[] = $unprocessed_ids;
            }
            elseif($param == 'values') {
                $args[] = $values;
            }
            // #todo - deprecate : use $auth instead
            elseif($param == 'user_id') {
                $auth = $this->container->get('auth');
                $user_id = $auth->userId();
                $args[] = $user_id;
            }
            elseif($param == 'lang') {
                $args[] = $lang;
            }
            elseif($param == 'self') {
                $args[] = $called_class::ids($unprocessed_ids)->lang($lang);
            }
        }

        try {
            if($reflectionMethod->isPrivate() || $reflectionMethod->isProtected()) {
                $reflectionMethod->setAccessible(true);
                $res = $reflectionMethod->invokeArgs(null, $args);
            }
            else {
                $res = $called_class::$called_method(...$args);
            }
            if(empty($ids) || $res !== null) {
                $result = $res;
            }
            // unstack global object_methods state
            $this->object_methods = $object_methods_state;
        }
        catch(\Throwable $e) {
            // #memo - there is no depth limit so, exceptions must be relayed to caller
            // unstack global object_methods state
            $this->object_methods = $object_methods_state;
            throw $e;
        }

        return $result;
    }

    /**
     * Invoke a callback from an object Class.
     * Default objects callback signature is `methodName($orm: object, $ids: array, $lang: string)`
     * There is no recursion protection and a same callback can be invoked several times without any restrictions.
     *
     * #todo - deprecate in favour to callonce()
     *
     * @param string    $class
     * @param string    $method
     * @param int[]     $ids
     * @param array     $values
     * @param array     $signature  (deprecated) List of parameters to relay to target method (required if differing from default).
     */
    public function call($class, $method, $ids, $values=[], $lang=null, $signature=['ids', 'values', 'lang']) {
        trigger_error("ORM::calling orm\ObjectManager::call {$class}::{$method}", EQ_REPORT_DEBUG);
        $result = [];

        $lang = ($lang)?$lang:constant('DEFAULT_LANG');
        $called_class = $class;
        $called_method = $method;

        $parts = explode('::', $method);
        $count = count($parts);

        if( $count < 1 || $count > 2 ) {
            throw new Exception("ObjectManager::call: invalid args ($method, $class)");
        }

        if( $count == 2 ) {
            $called_class = $parts[0];
            $called_method = $parts[1];
        }

        if(!method_exists($called_class, $called_method)) {
            trigger_error("ORM::ignoring non-existing method '$method' for class '$class'", EQ_REPORT_INFO);
            return $result;
        }

        $reflectionMethod = new \ReflectionMethod($called_class, $called_method);
        $methodParams = $reflectionMethod->getParameters();

        $args = [];
        foreach($methodParams as $methodParam) {
            $param = $methodParam->getName();
            if(in_array($param, ['om', 'orm'])) {
                $args[] = $this;
            }
            elseif(in_array($param, ['ids', 'oids'])) {
                $args[] = $ids;
            }
            elseif($param == 'values') {
                $args[] = $values;
            }
            elseif($param == 'lang') {
                $args[] = $lang;
            }
            elseif($param == 'self') {
                $args[] = $called_class::ids($ids)->lang($lang);
            }
        }

        try {
            $res = $called_class::$called_method(...$args);
            if($res !== null) {
                $result = $res;
            }
        }
        catch(\Exception $e) {
            $result = $e->getCode();
        }

        return $result;
    }

    /**
     * Retrieve the static instance of a given class (Model with default values).
     * This method is registered as autoload handler in `eq.lib.php`.
     *
     * @return boolean|Model   Returns the static instance of the model with default values. If no Model matches the class name returns false.
     */
    public function getModel($class) {
        try {
            $this->loadObjectClass($class);

            if($class::isAbstract()) {
                return false;
            }

            return $this->getStaticInstance($class);
        }
        catch(Exception $e) {
            return false;
        }
    }

    public function getLastError() {
        return $this->last_error;
    }

    /**
     * Checks whether a set of values is valid according to given class definition.
     * This is done using the class validation method.
     * Relations consistency check (verifying that targeted object(s) actually exist) is not performed here.
     *
     * Result example:
     *           "INVALID_PARAM": {
     *             "login": {
     *                 "invalid_email": "Login must be a valid email address."
     *               }
     *            }
     *
     * @param   string          $class          Entity name.
     * @param   array           $ids            Array of objects identifiers.
     * @param   array           $values         Associative array mapping fields names with values to be assigned to the object(s).
     * @param   boolean         $check_unique   Request check for unique constraints (related to getUnique method).
     * @param   boolean         $check_required Request check for required fields (and _self constraints).
     *
     * @return  array           Returns an associative array containing invalid fields with their associated error_message_id.
     *                          An empty array means all fields are valid. In case of error, the method returns a negative integer.
     */
    public function validate($class, $ids, $values, $check_unique=false, $check_required=false) {
        $res = [];
        $error_code = EQ_ERROR_UNKNOWN;

        /** @var \equal\orm\Model */
        $model = $this->getStaticInstance($class);
        $schema = $model->getSchema();


        /**
         * 1) REQUIRED constraint check
         */

        if($check_required) {
            foreach($schema as $field => $def) {
                if($def['type'] == 'computed') {
                    // computation might be done afterward (computed fields should not be marked as required)
                    continue;
                }
                // required fields must be provided and cannot be left/set to null
                if( ($def['required'] ?? false) ) {
                    if(!array_key_exists($field, $values)) {
                        $error_code = EQ_ERROR_MISSING_PARAM;
                        $res[$field]['missing_mandatory'] = 'Missing mandatory parameter.';

                        trigger_error(
                            "ORM::mandatory field `{$field}` is not provided for instance of `{$class}`",
                            EQ_REPORT_WARNING
                        );
                    }
                    elseif(is_null($values[$field])) {
                        $error_code = EQ_ERROR_INVALID_PARAM;
                        $res[$field]['null_mandatory'] = 'Mandatory field cannot be null.';

                        trigger_error(
                            "ORM::mandatory field `{$field}` is null for instance of `{$class}`",
                            EQ_REPORT_WARNING
                        );
                    }
                }
            }
        }


        /**
         * 2) MODEL constraint check
         */

        // get constraints defined in the model (schema)
        $constraints = $model->getConstraints();
        $secret_fields = [];
        // pass-1: append constraints implied by type and usage
        foreach($values as $field => $value) {
            /** @var Field */
            $f = $model->getField($field);
            if($f->getUsage()->getType() === 'secret') {
                $secret_fields[$field] = true;
            }
            foreach($f->getConstraints() as $error_id => $constraint) {
                if(!isset($constraint['function'])) {
                    continue;
                }
                if(is_callable($constraint['function'])) {
                    $closure = \Closure::fromCallable($constraint['function']);
                    $closure->bindTo($f->getUsage());
                    if(!isset($constraints[$field])) {
                        $constraints[$field] = [];
                    }
                    $constraints[$field][$error_id] = [
                            'message'   => $constraint['message'],
                            'function'  => $closure
                        ];
                }
            }
        }
        // pass-2: check constraints
        foreach($values as $field => $value) {
            if(!isset($constraints[$field]) || empty($constraints[$field])) {
                // ignore fields with no constraints
                continue;
            }
            if($value === null) {
                // null values bypass field constraints; required fields are checked separately when requested
                continue;
            }
            // prevent revealing secrets in logs
            $is_secret = isset($secret_fields[$field]);
            $reported_value = $is_secret ? '[redacted]' : $value;
            $excerpt = $is_secret
                ? '[redacted]'
                : mb_strimwidth(json_encode($value, JSON_UNESCAPED_UNICODE), 0, 100, '...');
            foreach($constraints[$field] as $error_id => $constraint) {
                if(!isset($constraint['function']) ) {
                    continue;
                }
                $validation_func = $constraint['function'];
                // #todo - use a single arg (validation should be independent from context, otherwise use cancreate/canupdate)
                if(is_callable($validation_func) && !call_user_func($validation_func, $value, $values)) {
                    if(!isset($constraint['message'])) {
                        $constraint['message'] = 'Invalid field.';
                    }
                    trigger_error("ORM::given value (`$reported_value`) for field `{$class}`::`{$field}` violates constraint : {$constraint['message']} [{$excerpt}]", EQ_REPORT_WARNING);
                    $error_code = EQ_ERROR_INVALID_PARAM;
                    if(!isset($res[$field])) {
                        $res[$field] = [];
                    }
                    $res[$field][$error_id] = $constraint['message'] . " [{$excerpt}]";
                }
            }
        }


        /**
         * 3) UNIQUE constraint check
         */

        if($check_unique && !count($res) && method_exists($model, 'getUnique')) {
            $uniques = $model->getResultingUniqueKeys();

            // load all fields involved in 'unique' constraints
            $unique_fields = [];
            foreach($uniques as $unique) {
                foreach($unique as $field) {
                    $unique_fields[] = $field;
                }
            }
            $extra_values = [];
            $extra_fields = array_diff(array_unique($unique_fields), array_keys($values));
            if(count($extra_fields)) {
                $extra_values = $this->read($class, $ids, $extra_fields);
            }

            $ids = (array) $ids;

            // $ids can be empty for validation at creation of new object
            if(empty($ids)) {
                // make sure we always have at least one id
                $ids[] = 0;
            }
            foreach($ids as $id) {
                foreach($uniques as $unique) {
                    $conflict_ids = [];
                    $domain = [];
                    foreach($unique as $field) {
                        // map unique fields with the given values
                        $value = null;
                        if(isset($values[$field])) {
                            $value = $values[$field];
                        }
                        elseif(isset($extra_values[$id][$field])) {
                            $value = $extra_values[$id][$field];
                        }
                        elseif(!isset($schema[$field])) {
                            // ignore non-exiting fields
                            continue;
                        }
                        // #memo - field involved in unique constraint can be left to null (unless marked as required)
                        if(is_null($value)) {
                            // if one of the value composing the key is null, we consider the object as valid (discard constraint)
                            continue 2;
                        }
                        $domain[] = [$field, '=', $value];
                    }
                    // search for objects already set with unique values
                    if(count($domain)) {
                        // force default 'state' condition (otherwise set in search method)
                        $domain[] = ['state', '<>', 'draft'];
                        // overload default 'deleted' condition (set in search method): we must be able to restore deleted objects
                        $domain[] = ['deleted', 'in', ['0', '1']];
                        // object does not conflict with itself
                        $domain[] = ['id', '<>', $id];
                        $conflict_ids = $this->search($class, $domain);
                        if($conflict_ids < 0) {
                            trigger_error("ORM::validate() - call to `search()` returned an error code: {$conflict_ids}", EQ_REPORT_WARNING);
                            // interrupt the process in case of system error (SQL)
                            return [];
                        }
                    }
                    // there is a violation : stop and fetch info about it
                    if(is_array($conflict_ids) && count($conflict_ids)) {
                        $unique_fields = json_encode($unique);
                        trigger_error("ORM::fields `{$unique_fields}` of class `{$class}` violates unique constraint with objects (".implode(',', $conflict_ids).")", EQ_REPORT_WARNING);
                        $error_code = EQ_ERROR_CONFLICT_OBJECT;
                        foreach($unique as $field) {
                            $res[$field] = ['duplicate_index' => 'unique constraint violation'];
                        }
                        // #memo - fail-fast leads to incomplete errors list in response
                        // break 2;
                    }
                }

                // loop only if some field impacted by the 'unique' constraint are not present in the received $values
                if(count($extra_fields) <= 0) {
                    break;
                }
            }

        }

        return (count($res)) ? [$error_code => $res] : [];
    }

    /**
     * Validates required fields against stored values patched with pending values.
     *
     * @param string    $class
     * @param int[]     $ids
     * @param array     $values
     * @param array     $schema
     * @param string    $lang
     *
     * @throws Exception
     */
    private function assertRequiredFields($class, $ids, $values, $schema, $lang) {
        if(!count($ids)) {
            return;
        }

        $required_fields = [];
        foreach($schema as $field => $def) {
            if(($def['type'] ?? null) === 'computed') {
                continue;
            }
            if(($def['required'] ?? false)) {
                $required_fields[] = $field;
            }
        }

        if(!count($required_fields)) {
            return;
        }

        $stored_fields = array_values(array_diff($required_fields, array_keys($values)));
        $stored_values = [];

        if(count($stored_fields)) {
            $stored_values = $this->read($class, $ids, $stored_fields, $lang);
            if(!is_array($stored_values)) {
                throw new Exception('required_validation_failed', $stored_values);
            }
        }

        foreach($ids as $id) {
            $effective_values = [];

            foreach($stored_fields as $field) {
                $stored_value = $stored_values[$id][$field] ?? null;
                if(!is_null($stored_value)) {
                    $effective_values[$field] = $stored_value;
                }
            }

            foreach($required_fields as $field) {
                if(array_key_exists($field, $values)) {
                    $effective_values[$field] = $values[$field];
                }
            }

            $errors = $this->validate($class, [$id], $effective_values, false, true);
            if(count($errors)) {
                $error_code = (int) array_key_first($errors);
                throw new Exception(serialize($errors[$error_code]), $error_code);
            }
        }
    }


    /**
     * Creates a new instance of given class and, if given, assigns values to targeted fields.
     *
     * Upon creation, the object is immediately written with the provided values and the default values defined by the Model class.
     * Unless `state` is explicitly set, the object is created directly in the 'instance' state.
     * In that case, `onafterinstantiate` is invoked after the creation hooks.
     * To keep the newly created object in the 'draft' state, `state` must explicitly be set to 'draft'.
     *
     *
     * @param  string       $class        Class of the object to create.
     * @param  array        $fields       Associative array mapping each field to its assigned value.
     * @param  string       $lang         Language in which to store multilang fields.
     * @param  boolean      $use_draft    If set to false, disables the re-use of outdated drafts (objects created as draft but not instantiated afterward).
     *
     * @return integer      The result is an identifier of the newly created object or, in case of error, the code of the error that was raised (by convention, error codes are negative integers).
     */
    public function create($class, $fields=[], $lang=null, $use_draft=true) {
        $res = 0;
        $lang = ($lang) ? $lang : constant('DEFAULT_LANG');

        // lock fields are exclusively controlled by the ORM
        unset($fields['locked'], $fields['lock']);

        try {
            // get DB handler (init DB connection if necessary)
            $db = $this->getDbHandler();
            // get static instance (checks that given class exists)
            $this->getStaticInstance($class);
            $object = new $class($fields);
            // retrieve schema
            $schema = $object->getSchema();
            $table_name = $this->getObjectTableName($class);
            $special_fields = Model::getSpecialColumns();

            // 1) set initial creation map with mandatory values

            $creation_array = [];
            foreach($special_fields as $field => $descr) {
                if(isset($object[$field])) {
                    $creation_array[$field] = $object[$field];
                }
            }
            // `model` is exclusively controlled by the ORM and cannot be supplied by callers.
            $creation_array['model'] = $class::getModelScope() ?? $class::getModelClass();

            // append mandatory unique fields (set as INDEX in DBMS)
            $uniques = $object->getResultingUniqueKeys();
            foreach($uniques as $unique) {
                foreach($unique as $field) {
                    if(!isset($fields[$field])) {
                        // #memo - we don't prevent missing values here, but
                        //  in case of redundant records with null value ID for key-fields, the subsequent call might lead to a SQL error
                        continue;
                    }
                    $creation_array[$field] = $fields[$field];
                }
            }

            // adapt creation map according to `id` & `creator` fields: these can be set to force resulting object
            if(!empty($fields)) {
                // use given id field as identifier, if any and valid
                if(isset($fields['id']) && is_numeric($fields['id'])) {
                    $creation_array['id'] = (int) $fields['id'];
                }
                // use given creator id, if any and valid
                if(isset($fields['creator']) && is_numeric($fields['creator'])) {
                    $creation_array['creator'] = (int) $fields['creator'];
                }
            }

            // 2) garbage collect: check for expired draft object

            // by default, request a new object ID
            $id = 0;

            if(!isset($creation_array['id'])) {
                if(constant('DRAFT_ENABLED') && $use_draft) {
                    // list ids of records having modification date older than DRAFT_VALIDITY
                    $ids = $this->search($class, [
                                ['state', '=', 'draft'],
                                // #todo - update search() so that we still use PHP timestamps at this stage
                                ['modified', '<', date("Y-m-d H:i:s", time()-(3600*24*constant('DRAFT_VALIDITY')))]
                            ],
                            ['id' => 'asc']
                        );
                    if(is_array($ids) && count($ids) && $ids[0] > 0) {
                        // use the oldest expired draft
                        $id = $ids[0];
                        // store the id to reuse
                        $creation_array['id'] = $id;
                        // and delete the associated record (might contain obsolete data)
                        $db->deleteRecords($table_name, [$id]);
                        trigger_error("ORM::found draft object in table $table_name with id $id.", EQ_REPORT_DEBUG);
                    }
                    else {
                        trigger_error("ORM::no reusable draft object found.", EQ_REPORT_DEBUG);
                    }
                }
            }
            else {
                // check if there is an object with same id
                $records = $db->getRecords($table_name, 'id', (array) $creation_array['id']);
                if($db->fetchArray($records)) {
                    trigger_error("ORM::duplicate ID found for object {$class} in table {$table_name} ({$creation_array['id']}).", EQ_REPORT_WARNING);
                    throw new Exception('duplicate_object_id', EQ_ERROR_CONFLICT_OBJECT);
                }
                $id = (int) $creation_array['id'];
            }

            // 3) create a new record with the found value, (if no id is given, the autoincrement will assign a value)

            $sql_values = [];
            /** @var \equal\data\adapt\DataAdapterProvider */
            $dap = $this->container->get('adapt');
            $adapter = $dap->get('sql');
            foreach($creation_array as $field => $value) {
                $f = new Field($schema[$field], $field);
                // adapt value to SQL
                $sql_values[$field] = $adapter->adaptOut($value, $f->getUsage());
            }
            $db->addRecords($table_name, array_keys($sql_values), [ array_values($sql_values) ]);

            if($id <= 0) {
                // id field is auto-increment: retrieve last value
                $id = $db->getLastId();
                if($id <= 0) {
                    throw new Exception('invalid_object_id', EQ_ERROR_UNKNOWN);
                }
                $this->cache[$table_name][$id][$lang] = $creation_array;
            }
            // in any case, we return the object id
            $res = $id;

            // 4) update new object with given fields values, if any

            // build creation array with actual object values (#memo - fields are mapped with PHP values, not SQL)
            $creation_array = array_merge( $creation_array, $object->getValues(), $fields );
            // request an object update (flag call with '$create')
            $res_w = $this->update($class, $id, $creation_array, $lang, true);
            // if write method generated an error, return error code instead of object id
            if($res_w < 0) {
                $res = $res_w;
            }

            // 5) force computing 'instant' computed fields
            $map_instant_fields = [];

            foreach($schema as $field => $descriptor) {
                if($descriptor['type'] == 'computed' && ($descriptor['instant'] ?? false) == true) {
                    $map_instant_fields[$field] = true;
                }
            }
            // re-compute local 'instant' computed field, if any
            if(count($map_instant_fields)) {
                $this->load($class, (array) $id, array_keys($map_instant_fields), $lang);
            }

            // 6) call creation hooks (the object can still be a draft at this point)
            // #memo - update() targets the instance state when `state` is omitted; creation hooks
            // that must preserve a draft should use write(), or pass the current state explicitly.
            if(($this->enabled_events & self::EVENTS_CLASS_ONCREATE) === self::EVENTS_CLASS_ONCREATE) {
                if(method_exists($class, 'oncreate')) {
                    $this->callonce($class, 'oncreate', (array) $id, $creation_array, $lang);
                }
                if(method_exists($class, 'onaftercreate')) {
                    $this->callonce($class, 'onaftercreate', (array) $id, $creation_array, $lang);
                }
            }

            // creation directly as an instance performs both creation and instantiation
            $creation_state = array_key_exists('state', $fields) ? $fields['state'] : 'instance';
            if($res > 0 && $creation_state === 'instance'
                && ($this->enabled_events & self::EVENTS_CLASS_ONAFTERINSTANTIATE) === self::EVENTS_CLASS_ONAFTERINSTANTIATE
                && method_exists($class, 'onafterinstantiate')) {
                $this->callonce($class, 'onafterinstantiate', (array) $id, ['state' => 'instance'], $lang);
            }
        }
        catch(\Exception $e) {
            trigger_error("ORM::".$e->getMessage(), EQ_REPORT_WARNING);
            $this->last_error = $e->getMessage();
            $res = $e->getCode();
        }
        return $res;
    }

    /**
     * Creates a new draft object of given class and, if given, assigns values to targeted fields.
     *
     * This method creates a persistent ORM object that remains in draft state and triggers the same
     * creation callbacks as create() with an explicit `state` set to `draft`.
     *
     * @param  string       $class        Class of the object to create.
     * @param  array        $fields       Associative array mapping each field to its assigned value.
     * @param  string       $lang         Language in which to store multilang fields.
     *
     * @return integer      Identifier of the newly created object, or a negative error code.
     */
    public function draft($class, $fields=[], $lang=null) {
        if(!is_array($fields)) {
            $fields = (array) $fields;
        }

        $fields['state'] = 'draft';

        return $this->create($class, $fields, $lang);
    }

    /**
     * Instantiates existing draft objects without replaying draft changes.
     *
     * This method performs the explicit `draft` to `instance` state transition. It does not
     * rebuild the draft update history, does not trigger field `onupdate` callbacks, and only
     * invokes `onafterinstantiate` after the state change.
     *
     * @param   string    $class        Class of the objects to instantiate.
     * @param   mixed     $ids          Identifier(s) of the object(s) to instantiate.
     * @param   string    $lang         Language under which fields have to be checked.
     *
     * @return  int|int[] Returns an array of instantiated ids, or an error identifier in case an error occurred.
     */
    public function instantiate($class, $ids=null, $lang=null) {
        $res = [];
        $lang = ($lang) ? $lang : constant('DEFAULT_LANG');

        try {
            // get DB handler (init DB connection if necessary)
            $this->getDbHandler();

            // get static instance (checks that given class exists)
            $object = $this->getStaticInstance($class);
            $schema = $object->getSchema();
            $table_name = $this->getObjectTableName($class);

            // ignore non-existing ids
            $ids = $this->filterExistingIdentifiers($class, $ids);

            if(empty($ids)) {
                trigger_error("ORM::ignoring call with no existing ids", EQ_REPORT_INFO);
                return [];
            }

            $objects = $this->read($class, $ids, ['state'], $lang);
            if(!is_array($objects)) {
                throw new Exception('unable_to_read_object_state', $objects);
            }

            foreach($ids as $oid) {
                if(($objects[$oid]['state'] ?? null) !== 'draft') {
                    throw new Exception('object_not_draft', EQ_ERROR_INVALID_PARAM);
                }
            }

            $event_values = ['state' => 'instance'];

            $this->assertRequiredFields($class, $ids, $event_values, $schema, $lang);

            $errors = $this->validate($class, $ids, [], true);
            if(count($errors)) {
                $error_code = (int) array_key_first($errors);
                throw new Exception(serialize($errors[$error_code]), $error_code);
            }

            /** @var \equal\auth\AuthenticationManager */
            $auth = $this->container->get('auth');
            $values = [
                'state'    => 'instance',
                'modified' => time(),
                'modifier' => $auth->userId() ?: EQ_ROOT_USER_ID
            ];

            foreach($ids as $oid) {
                foreach($values as $field => $value) {
                    $this->cache[$table_name][$oid][constant('DEFAULT_LANG')][$field] = $value;
                }
            }

            $this->store($class, $ids, array_keys($values), $lang);

            $res = $ids;

            if(($this->enabled_events & self::EVENTS_CLASS_ONAFTERINSTANTIATE) === self::EVENTS_CLASS_ONAFTERINSTANTIATE) {
                if(method_exists($class, 'onafterinstantiate')) {
                    $this->callonce($class, 'onafterinstantiate', $ids, $event_values, $lang);
                }
            }
        }
        catch(Exception $e) {
            trigger_error("ORM::" . $e->getMessage(), EQ_REPORT_ERROR);
            $this->last_error = $e->getMessage();
            $res = $e->getCode();
        }

        return $res;
    }

    /**
     * Persists the same field values on every selected object as a privileged technical write.
     *
     * This low-level method performs NO:
     *   - capabilities, ACL or operation-policy checks
     *   - data validation
     *   - entity and field lifecycle callbacks
     *   - dependent-field invalidation/recomputation
     *   - automatic workflow transitions
     *   - lifecycle changes on `state` field
     *
     * @param   string      $class   Class of the objects to write.
     * @param   mixed       $ids     Identifier(s) of the object(s) to update.
     * @param   mixed       $fields  Array mapping field names to values to assign.
     * @param   string|null $lang    Language under which fields have to be stored.
     *
     * @return  int|int[]  Updated existing ids, an empty array when none exist, or a negative error code.
     */
    public function write($class, $ids=null, $fields=null, $lang=null) {
        // init result
        $res = [];
        $lang = ($lang) ? $lang : constant('DEFAULT_LANG');

        try {
            // get DB handler (init DB connection if necessary)
            $this->getDbHandler();

            // cast fields to an array (passing a single field is accepted)
            if(!is_array($fields)) {
                $fields = (array) $fields;
            }

            // get static instance (checks that given class exists)
            $object = $this->getStaticInstance($class);
            // retrieve schema
            $schema = $object->getSchema();
            // retrieve name of the DB table associated with the class
            $table_name = $this->getObjectTableName($class);

            // ignore non-existing ids
            $ids = $this->filterExistingIdentifiers($class, $ids);

            if(empty($ids)) {
                trigger_error("ORM::ignoring call with no existing ids", EQ_REPORT_INFO);
                return [];
            }

            // ids that are left are the ones of the objects that will be written
            $res = $ids;

            // remove unknown fields and prevent updating reserved fields (id, model, creator, created, locked, lock, state)
            $fields = array_filter(
                $fields,
                fn($name) => isset($schema[$name]) && !in_array($name, ['id', 'model', 'creator', 'created', 'locked', 'lock', 'state'], true),
                ARRAY_FILTER_USE_KEY
            );

            /** @var \equal\auth\AuthenticationManager */
            $auth = $this->container->get('auth');
            $fields['modified'] = time();
            $fields['modifier'] = $auth->userId() ?: EQ_ROOT_USER_ID;

            // update internal buffer with given values
            foreach($ids as $oid) {
                foreach($fields as $field => $value) {
                    // assign cache to object values
                    $target_lang = $this->getCacheLang($lang, $schema[$field]['multilang'] ?? false);
                    $this->cache[$table_name][$oid][$target_lang][$field] = $value;
                }
            }

            // write selected fields to DB
            $this->store($class, $ids, array_keys($fields), $lang);
        }
        catch(Exception $e) {
            trigger_error("ORM::" . $e->getMessage(), EQ_REPORT_ERROR);
            $this->last_error = $e->getMessage();
            $res = $e->getCode();
        }

        return $res;
    }

    /**
     * Updates specified fields of selected objects and stores changes into database.
     *
     * @param   string    $class        Class of the objects to write.
     * @param   mixed     $ids          Identifier(s) of the object(s) to update (accepted types: array, integer, numeric string).
     * @param   mixed     $fields       Array mapping fields names with the value (PHP) to which they must be set.
     * @param   string    $lang         Language under which fields have to be stored (only relevant for multilang fields).
     * @param   bool      $create       System flag to process the update in a creation context (uses field creation callbacks and suppresses update and instantiate hooks).
     * @param   bool      $touch        If set to false, the `modified` field is not updated with the current timestamp.
     *
     * @return  int|int[] Returns an array of updated ids, or an error identifier in case an error occurred.
     */
    public function update($class, $ids, $fields, $lang=null, $create=false, $touch=true) {
        // init result
        $res = [];
        $lang = ($lang) ? $lang : constant('DEFAULT_LANG');

        try {
            // get DB handler (init DB connection if necessary)
            $db = $this->getDbHandler();

            // 1) pre-processing - $fields and $ids sanitization

            // cast fields to an array (passing a single field is accepted)
            if(!is_array($fields)) {
                $fields = (array) $fields;
            }

            // get static instance (checks that given class exists)
            $object = $this->getStaticInstance($class);
            // retrieve schema
            $schema = $object->getSchema();
            // retrieve name of the DB table associated with the class
            $table_name = $this->getObjectTableName($class);

            // ignore non-existing ids
            $ids = $this->filterExistingIdentifiers($class, $ids);

            if(empty($ids)) {
                trigger_error("ORM::ignoring call with no existing ids", EQ_REPORT_INFO);
                return [];
            }

            // remaining ids are the ones of the objects that will be written
            $res = $ids;

            // remove unknown fields and prevent updating reserved fields (id, model, creator, created, locked, lock)
            $fields = array_filter($fields, function($field) use ($schema) {
                        return isset($schema[$field]) && !in_array($field, ['id', 'model', 'creator', 'created', 'locked', 'lock']);
                    },
                    ARRAY_FILTER_USE_KEY
                );

            // determine the target state for this write cycle
            // #memo - by convention, writing an object makes it an instance unless state is explicitly set
            $target_state = array_key_exists('state', $fields) ? $fields['state'] : 'instance';

            // #memo - once instantiated, an object cannot be set back to draft through `update()`
            if(!$create && $target_state === 'draft') {
                $objects = $this->read($class, $ids, ['state'], $lang);

                if(is_array($objects) && count($objects)) {
                    $ids = array_values(array_filter($ids, function($oid) use($objects) {
                        return isset($objects[$oid]) && ($objects[$oid]['state'] ?? null) === 'draft';
                    }));

                    if(empty($ids)) {
                        return [];
                    }

                    $res = $ids;
                }
            }

            // ensure that implicit target state is actually stored (this also matters during create(), if state was not present in $fields)
            if(!array_key_exists('state', $fields)) {
                $fields['state'] = $target_state;
            }

            if($touch) {
                $fields['modified'] = time();
            }

            $instantiated_ids = [];

            if($target_state === 'instance') {
                if($create) {
                    // in creation context, the object becomes an instance as part of this cycle
                    // if state=draft was explicitly provided, target_state is draft and this block is skipped
                    $instantiated_ids = $ids;
                }
                else {
                    // existing objects: only trigger when there is an actual transition to instance
                    $objects = $this->read($class, $ids, ['state'], $lang);

                    if(is_array($objects) && count($objects)) {
                        foreach($ids as $oid) {
                            if(isset($objects[$oid]) && ($objects[$oid]['state'] ?? null) !== 'instance') {
                                $instantiated_ids[] = $oid;
                            }
                        }
                    }
                }
            }


            $updated_ids = array_values(array_diff($ids, $instantiated_ids));

            $this->assertRequiredFields($class, $instantiated_ids, $fields, $schema, $lang);


            // 4) call 'onbeforeinstantiate' only for existing drafts about to become instances
            if(!$create && count($instantiated_ids) && ($this->enabled_events & self::EVENTS_CLASS_ONBEFOREINSTANTIATE) === self::EVENTS_CLASS_ONBEFOREINSTANTIATE) {
                if(method_exists($class, 'onbeforeinstantiate')) {
                    $this->callonce($class, 'onbeforeinstantiate', $instantiated_ids, $fields, $lang);
                }
            }


            // 5) call 'onbeforeupdate' hook : notify objects that they're about to be updated with given values
            if(!$create && count($updated_ids) && ($this->enabled_events & self::EVENTS_CLASS_ONBEFOREUPDATE) === self::EVENTS_CLASS_ONBEFOREUPDATE) {
                if(method_exists($class, 'onbeforeupdate')) {
                    $this->callonce($class, 'onbeforeupdate', $updated_ids, $fields, $lang);
                }
            }


            // 6) update objects

            // remember callbacks that are triggered by the update
            $oncreate_fields = [];
            $onupdate_fields = [];
            $onrevert_fields = [];
            $instant_fields = [];

            // update internal buffer with given values
            foreach($ids as $oid) {
                foreach($fields as $field => $value) {
                    // remember fields whose modification triggers an onupdate event
                    // #memo - computed fields assigned to null are meant to be re-computed without triggering onupdate
                    if($schema[$field]['type'] != 'computed') {
                        if(isset($schema[$field]['onupdate'])) {
                            $onupdate_fields[] = $field;
                        }
                        if(isset($schema[$field]['oncreate'])) {
                            $oncreate_fields[] = $field;
                        }
                    }
                    else {
                        if(!is_null($value)) {
                            if(isset($schema[$field]['onupdate'])) {
                                $onupdate_fields[] = $field;
                            }
                        }
                        else {
                            if(isset($schema[$field]['onrevert'])) {
                                $onrevert_fields[] = $field;
                            }
                            if(isset($schema[$field]['instant']) && $schema[$field]['instant']) {
                                $instant_fields[$field] = true;
                            }
                        }
                    }
                    // assign cache to object values
                    $target_lang = $this->getCacheLang($lang, $schema[$field]['multilang'] ?? false);
                    $this->cache[$table_name][$oid][$target_lang][$field] = $value;
                }
            }


            // 7) write selected fields to DB

            $this->store($class, $ids, array_keys($fields), $lang);


            // 8) handle the resetting of dependent computed fields

            // #memo - upon creation computed fields are left to null, unless explicitly assigned (in $fields) or marked as `instant`

            $dependents = [
                'primary' => [],
                'related' => []
            ];

            foreach($fields as $field => $value) {
                // remember fields whose modification triggers resetting computed fields
                // #todo - deprecate 'dependencies' : use dependents
                if(isset($schema[$field]['dependencies'])) {
                    foreach((array) $schema[$field]['dependencies'] as $dependent) {
                        if(!isset($fields[$dependent])) {
                            $dependents['primary'][$dependent] = true;
                        }
                    }
                }

                if(isset($schema[$field]['dependents'])) {
                    foreach((array) $schema[$field]['dependents'] as $key => $val) {
                        // handle array notation
                        if(!is_numeric($key)) {
                            if(!isset($dependents['related'][$key])) {
                                $dependents['related'][$key] = [];
                            }
                            $dependents['related'][$key] = array_merge($dependents['related'][$key], (array) $val);
                        }
                        elseif(!isset($fields[$val])) {
                            $dependents['primary'][$val] = true;
                        }
                    }
                }
            }

            if(!$create) {
                // read all target fields at once
                $this->load($class, $ids, array_keys($dependents['related']), $lang);

                foreach($dependents['related'] as $field => $subfields) {
                    $target_lang = $this->getCacheLang($lang, $schema[$field]['multilang'] ?? false);
                    $values = [];
                    foreach($subfields as $subfield) {
                        $values[$subfield] = null;
                    }
                    foreach($ids as $oid) {
                        if(!isset($this->cache[$table_name][$oid][$target_lang][$field])) {
                            continue;
                        }
                        $target_ids = (array) $this->cache[$table_name][$oid][$target_lang][$field];
                        // allow cascade update (circular dependencies are checked in `core_test_package`)
                        $this->update($schema[$field]['foreign_object'], $target_ids, $values, $lang);
                    }
                }
            }

            // handle fields that must be re-computed instantly
            $values = [];
            foreach(array_keys($dependents['primary']) as $field) {
                if(isset($schema[$field]) && $schema[$field]['type'] == 'computed') {
                    if(isset($schema[$field]['instant']) && $schema[$field]['instant']) {
                        $instant_fields[$field] = true;
                    }
                    $values[$field] = null;
                }
            }

            if(!$create && count($values)) {
                // allow cascade update (circular dependencies are checked in `core_test_package`)
                $this->update($class, $ids, $values, $lang, false, false);
            }

            if(count($instant_fields)) {
                // re-compute local 'instant' computed field
                $this->load($class, $ids, array_keys($instant_fields), $lang);
            }


            // 9) handle fields onupdate & onrevert events, if any

            // draft creation always uses field oncreate callbacks, never field onupdate callbacks
            if(!$create || (constant('ORM_EVENTS_FORCE_ONUPDATE_AT_CREATION') && $target_state !== 'draft')) {
                // #memo - this must be done after modifications otherwise object values might be outdated
                if(count($onupdate_fields) && ($this->enabled_events & self::EVENTS_FIELD_ONUPDATE) === self::EVENTS_FIELD_ONUPDATE) {
                    // #memo - several onupdate callbacks can, in turn, trigger a same other callback, which must then be called as many times as necessary
                    foreach($onupdate_fields as $field) {
                        // run onupdate callback (ignore undefined methods)
                        $this->callonce($class, $schema[$field]['onupdate'], $ids, $fields, $lang);
                    }
                }
                if(count($onrevert_fields) && ($this->enabled_events & self::EVENTS_FIELD_ONREVERT) === self::EVENTS_FIELD_ONREVERT) {
                    foreach($onrevert_fields as $field) {
                        // run onrevert callback (ignore undefined methods)
                        $this->callonce($class, $schema[$field]['onrevert'], $ids, $fields, $lang);
                    }
                }
            }
            else {
                // #memo - this must be done after modifications otherwise object values might be outdated
                if(count($oncreate_fields) && ($this->enabled_events & self::EVENTS_FIELD_ONCREATE) === self::EVENTS_FIELD_ONCREATE) {
                    // #memo - several onupdate callbacks can, in turn, trigger a same other callback, which must then be called as many times as necessary
                    foreach($oncreate_fields as $field) {
                        // run oncreate callback (ignore undefined methods)
                        $this->callonce($class, $schema[$field]['oncreate'], $ids, $fields, $lang);
                    }
                }
            }

            // 10) handle automatic transitions

            foreach($ids as $object_id) {
                // for each object, we must retrieve the status field
                $transitions = $this->getTransitionCandidates($class, $object_id, array_keys($fields));
                foreach($transitions as $transition) {
                    $t_res = $this->transition($class, (array) $object_id, $transition);
                    // transition succeeded
                    if(count($t_res) == 0) {
                        // there should be only one applicable transition: process next object
                        break;
                    }
                }
            }

            if(!$create && count($updated_ids) && ($this->enabled_events & self::EVENTS_CLASS_ONAFTERUPDATE) === self::EVENTS_CLASS_ONAFTERUPDATE) {
                if(method_exists($class, 'onupdate')) {
                    $this->callonce($class, 'onupdate', $updated_ids, $fields, $lang);
                }
                if(method_exists($class, 'onafterupdate')) {
                    $this->callonce($class, 'onafterupdate', $updated_ids, $fields, $lang);
                }
            }

            // creation directly as an instance is not a draft-to-instance transition
            if(!$create && count($instantiated_ids) && ($this->enabled_events & self::EVENTS_CLASS_ONAFTERINSTANTIATE) === self::EVENTS_CLASS_ONAFTERINSTANTIATE) {
                if(method_exists($class, 'oninstantiate')) {
                    $this->callonce($class, 'oninstantiate', $instantiated_ids, $fields, $lang);
                }
                if(method_exists($class, 'onafterinstantiate')) {
                    $this->callonce($class, 'onafterinstantiate', $instantiated_ids, $fields, $lang);
                }
            }

            // 11) upon state update (to 'archived' or 'deleted'), remove any pending alert related to the object
            // #todo - move this to a dedicated controller for CRON

            if(isset($fields['state']) && !in_array($fields['state'], ['draft', 'instance'])) {
                $messages_ids = $this->search('core\alert\Message', [ ['object_class', '=', $class], ['object_id', 'in', $ids] ] );
                if($messages_ids) {
                    $this->delete('core\alert\Message', $messages_ids, true);
                }
            }

        }
        catch(Exception $e) {
            trigger_error("ORM::".$e->getMessage(), EQ_REPORT_ERROR);
            $this->last_error = $e->getMessage();
            $res = $e->getCode() < 0 ? $e->getCode() : EQ_ERROR_UNKNOWN;
        }

        return $res;
    }

    /**
     * Reads a collection of objects from a given class, based on a list of identifiers.
     *
     * @param   string     $class       Class of the objects to retrieve.
     * @param   mixed      $ids         Identifier(s) of the object(s) to retrieve (accepted types: array, integer, string).
     * @param   mixed      $fields      Name(s) of the field(s) to retrieve (accepted types: array, string).
     * @param   string     $lang        Language under which return fields values (only relevant for multilang fields).
     *
     * @return  int|Model[]  Returns an associative array mapping Model instances for each requested id ($ids order is maintained). If an error occurs, the ID of the raised error is returned.
     */
    public function read($class, $ids=null, $fields=null, $lang=null) {
        // init result
        $res = [];
        $lang = $lang ?? constant('DEFAULT_LANG');

        try {
            // get DB handler (init DB connection if necessary)
            $db = $this->getDbHandler();

            // 1) pre-processing: params sanitization

            // cast fields to an array (passing a single field is accepted)
            // #memo - duplicate fields are allowed in $fields array: the value will be loaded once and returned as many times as requested
            if(!is_array($fields)) {
                $fields = (array) $fields;
            }

            // get static instance (check that given class exists)
            /** @var \equal\orm\Model */
            $model = $this->getStaticInstance($class);
            $schema = $model->getSchema();
            // retrieve name of the DB table associated with the class
            $table_name = $this->getObjectTableName($class);
            // keep only valid objects identifiers
            $ids = $this->filterExistingIdentifiers($class, $ids);
            // if no ids were specified, the result is an empty list (array)
            if(empty($ids)) {
                return $res;
            }
            // init resulting array
            foreach($ids as $oid) {
                // #memo - $model is a Model instance with default values
                $res[$oid] = clone $model;
                // discard fields that weren't requested
                foreach($schema as $field => $descriptor) {
                    if(!in_array($field, $fields)) {
                        unset($res[$oid][$field]);
                    }
                }
            }

            // 2) pre-processing: $fields preparation

            $requested_fields = [];
            $dot_fields = [];

            // check fields validity
            foreach($fields as $key => $field) {
                // handle fields with 'dot' notation
                if(is_string($field) && strpos($field, '.') > 0) {
                    [$root_field, $sub_path] = explode('.', $field, 2);

                    // dot fields are handled in a dedicated step
                    unset($fields[$key]);

                    if($sub_path === '' || !isset($schema[$root_field])) {
                        trigger_error(
                            "ORM::unknown field '$root_field.$sub_path' for class '$class'",
                            EQ_REPORT_WARNING
                        );
                        continue;
                    }

                    $dot_fields[] = $field;
                }
                // invalid field
                elseif(!isset($schema[$field])) {
                    // drop invalid fields
                    unset($fields[$key]);
                    trigger_error("ORM::unknown field '$field' for class : '$class'", EQ_REPORT_WARNING);
                }
                else {
                    // handle aliases
                    while($schema[$field]['type'] == 'alias') {
                        $field = $schema[$field]['alias'];
                    }
                    $requested_fields[] = $field;
                }
            }

            // #memo - this is necessary when non-ACL policies are set, otherwise it is redundant with access::isAllowed(R_READ)
            /*
            // #moved to Collection
            $canread = $this->callonce($class, 'canread', $ids, $requested_fields, $lang);
            if($canread > 0 && !empty($canread)) {
                throw new \Exception(serialize($canread), EQ_ERROR_NOT_ALLOWED);
            }
            */

            // 3) check, amongst requested fields, which ones are not yet present in the internal buffer

            if(count($requested_fields)) {
                // if internal buffer is empty, query the DB to load all fields from requested objects
                if(empty($this->cache) || !isset($this->cache[$table_name])) {
                    $this->load($class, $ids, $requested_fields, $lang);
                }
                // check if all objects are fully loaded
                else {
                    // build the 'broadest' missing fields array (to load fields in bulk)
                    $fields_missing = [];
                    foreach($requested_fields as $key => $field) {
                        $target_lang = $this->getCacheLang($lang, $schema[$field]['multilang'] ?? false);

                        foreach($ids as $oid) {
                            if($schema[$field]['type'] === 'computed'
                                && empty($schema[$field]['store'])
                                // #memo - non-stored computed fields may have a value that relies on other objects/fields that might change within the same cycle, and thus cannot be cached (must be re-computed at each read)
                                // && !isset($this->cache[$table_name][$oid][$target_lang][$field])
                            ) {
                                $fields_missing[] = $field;
                                continue;
                            }
                            // prevent using cache for one2many fields : cache can become inconsistent in case of cross updates
                            // #todo - use the cache for m2m relations (using the rel table)
                            if(in_array($schema[$field]['type'], ['one2many', 'many2many']) || !isset($this->cache[$table_name][$oid][$target_lang][$field])) {
                                $fields_missing[] = $field;
                                break;
                            }
                        }
                    }
                    if(!empty($fields_missing)) {
                        $this->load($class, $ids, $fields_missing, $lang);
                    }
                }

                // 4) build result by reading from internal buffer

                foreach($ids as $oid) {
                    if(!isset($this->cache[$table_name][$oid]) || empty($this->cache[$table_name][$oid])) {
                        trigger_error("ORM::unknown or empty object $class [$oid]", EQ_REPORT_WARNING);
                        continue;
                    }
                    // first pass : retrieve fields values
                    foreach($fields as $key => $field) {
                        // handle aliases
                        $target_field = $field;
                        while($schema[$target_field]['type'] == 'alias') {
                            $target_field = $schema[$target_field]['alias'];
                        }

                        // use final notation
                        $res[$oid][$field] = $this->getCachedValue(
                            $table_name,
                            $oid,
                            $target_field,
                            $lang,
                            $schema[$target_field]['multilang'] ?? false
                        );
                    }
                }
            }

            // 5) handle dot fields

            // create a map associating fields with all subfields
            $map_dot_fields = [];
            foreach($dot_fields as $path) {
                // extract sub field and remainder
                $parts = explode('.', $path, 2);
                // left side of the first dot
                $field = $parts[0];
                if(!isset($map_dot_fields[$field])) {
                    $map_dot_fields[$field] = [];
                }
                $map_dot_fields[$field][] = $parts[1];
            }

            // read all dot fields at once
            $this->load($class, $ids, array_keys($map_dot_fields), $lang);

            // recursively read sub objects
            foreach($map_dot_fields as $field => $sub_fields) {
                foreach($sub_fields as $sub_path) {
                    // retrieve final type of targeted field
                    $f = $model->getField($field);
                    if(!$f) {
                        trigger_error(
                            "ORM::unknown field '$field' for class '$class'",
                            EQ_REPORT_WARNING
                        );
                        continue;
                    }
                    $descriptor = $f->getDescriptor();
                    if(!$descriptor || !isset($descriptor['result_type']) || !isset($descriptor['foreign_object'])) {
                        // ignore invalid descriptors
                        continue;
                    }
                    $field_type = $descriptor['result_type'];
                    if(!$field_type || !in_array($field_type, ['many2one', 'one2many', 'many2many'])) {
                        // ignore non-relational fields
                        continue;
                    }
                    // recursively read sub objects for each object
                    // #todo - this could be improved by loading all targeted objects for current collection at once
                    foreach($ids as $oid) {
                        // #memo - for unreachable values, m2o are always set to null, and m2m or o2m to an empty array
                        $sub_ids = (array) $this->getCachedValue(
                            $table_name,
                            $oid,
                            $field,
                            $lang,
                            $schema[$field]['multilang'] ?? false
                        );
                        if(count($sub_ids)) {
                            $sub_values = $this->read($descriptor['foreign_object'], $sub_ids, (array) $sub_path, $lang);
                            if(!is_array($sub_values) || !count($sub_values)) {
                                continue;
                            }
                            if($field_type == 'many2one') {
                                $odata = reset($sub_values);
                                if(is_array($odata) || is_a($odata, Model::getType())) {
                                    $res[$oid][$field.'.'.$sub_path] = $odata[$sub_path];
                                }
                            }
                            else {
                                $res[$oid][$field.'.'.$sub_path] = $sub_values;
                            }
                        }
                    }
                }
            }
        }
        catch(Exception $e) {
            trigger_error("ORM::".$e->getMessage(), EQ_REPORT_ERROR);
            $res = $e->getCode();
        }
        return $res;
    }


    /**
     * Removes objects directly without lifecycle callbacks.
     *
     * This is the explicit technical variant of delete() and performs a hard deletion.
     *
     * @param   string  $class          Class of the object to remove.
     * @param   array   $ids            Array of ids of the objects to remove.
     *
     * @return  integer|array   Returns a list of removed ids, or an error identifier in case an error occurred.
     */
    public function remove($class, $ids) {
        $res = [];

        try {
            // get DB handler (init DB connection if necessary)
            $db = $this->getDbHandler();

            // keep only valid objects identifiers
            $ids = $this->filterExistingIdentifiers($class, $ids);
            if(empty($ids)) {
                return $res;
            }

            $res = $ids;

            // retrieve targeted Model
            $model = $this->getStaticInstance($class);
            $schema = $model->getSchema();
            $table_name = $this->getObjectTableName($class);

            // remove binaries and clean relations
            foreach($schema as $field => $def) {
                if(!in_array($def['type'], ['binary', 'one2many', 'many2many'])) {
                    continue;
                }
                switch($def['type']) {
                    case 'binary':
                        if(constant('FILE_STORAGE_MODE') == 'FS') {
                            // retrieve unique name  `package/class/field/oid.lang`
                            $path = realpath(EQ_BASEDIR) . '/bin/' . sprintf("%s/%s", str_replace('_', '/', $table_name), $field);
                            foreach($ids as $oid) {
                                $filename = $path . '/' . FSManipulator::getSegmentedPath(sprintf("%011d", $oid));
                                // remove binary for all langs
                                foreach(glob("$filename.*") as $filename) {
                                    if(!unlink($filename)) {
                                        throw new \Exception("cannot_remove_file");
                                    }
                                }
                            }
                        }
                        break;
                    case 'one2many':
                        if(isset($def['foreign_object']) && isset($def['foreign_field'])) {
                            $rel_ids = [];
                            $rel_res = $this->read($class, $ids, $field);
                            if(!is_array($rel_res) || count($rel_res) <= 0) {
                                break;
                            }
                            array_map(function ($item) use($field, &$rel_ids) { $rel_ids = array_merge($rel_ids, $item[$field]);}, $rel_res);

                            $rel_schema = $this->getObjectSchema($def['foreign_object']);
                            switch($rel_schema[$def['foreign_field']]['ondelete'] ?? null) {
                                case 'cascade':
                                    $this->remove($def['foreign_object'], $rel_ids);
                                    break;
                                case 'null':
                                    $this->write($def['foreign_object'], $rel_ids, [$def['foreign_field'] => null]);
                                    break;
                            }
                        }
                        break;
                    case 'many2many':
                        // delete * from $def['rel_table'] where $def['rel_local_key'] in $ids
                        $this->db->deleteRecords(
                            $def['rel_table'],
                            $ids,
                            null,
                            $schema[$field]['rel_local_key']
                        );
                        break;
                }
            }

            // delete targeted objects
            $db->deleteRecords($table_name, $ids);

            // remove translations, if any
            $this->db->deleteRecords(
                    'core_translation',
                    $ids, [
                        [
                            ['object_class', '=', self::getObjectRootClass($class)]
                        ]
                    ],
                    'object_id'
                );

            // remove objects from cache
            foreach($ids as $oid) {
                unset($this->cache[$table_name][$oid]);
            }
        }
        catch(Exception $e) {
            trigger_error("ORM::" . $e->getMessage(), EQ_REPORT_ERROR);
            $this->last_error = $e->getMessage();
            $res = $e->getCode();
        }
        return $res;
    }


    /**
     * Deletes an object permanently or put it in the "trash bin" (i.e. setting the 'deleted' flag to 1).
     *
     * @param   string  $class          Class of the object to delete.
     * @param   array   $ids            Array of ids of the objects to delete.
     * @param   boolean $permanent      Flag for soft deleted (marked as deleted) or hard deletion (removed from DB).
     *
     * @return  integer|array   Returns a list of ids of deleted objects, or an error identifier in case an error occurred.
     */
    public function delete($class, $ids, $permanent=false) {
        $res = [];

        try {
            // get DB handler (init DB connection if necessary)
            $db = $this->getDbHandler();

            // 1) pre-processing

            // keep only valid objects identifiers
            $ids = $this->filterExistingIdentifiers($class, $ids);
            // if no ids were specified, the result is an empty list (array)
            if(empty($ids)) return $res;
            // ids that are left are the ones of the objects that will be (marked as) deleted
            $res = $ids;
            // retrieve targeted Model
            $model = $this->getStaticInstance($class);
            $schema = $model->getSchema();
            $table_name = $this->getObjectTableName($class);

            // 2) make sure objects in the collection can be deleted

            /*
            // #moved to Collection
            $candelete = $this->call($class, 'candelete', $ids, [], null, ['ids']);
            if(!empty($candelete)) {
                throw new \Exception(serialize($candelete), EQ_ERROR_NOT_ALLOWED);
            }
            */

            // 3) call 'ondelete' hook : notify objects that they're about to be deleted

            if(($this->enabled_events & self::EVENTS_CLASS_ONBEFOREDELETE) === self::EVENTS_CLASS_ONBEFOREDELETE) {
                if(method_exists($class, 'onbeforedelete')) {
                    $this->callonce($class, 'onbeforedelete', $ids);
                }
                if(method_exists($class, 'ondelete')) {
                    $this->callonce($class, 'ondelete', $ids);
                }
            }

            // 4) cascade deletions / relations updates

            foreach($schema as $field => $def) {
                if(!in_array($def['type'], ['binary', 'one2many', 'many2many'])) {
                    continue;
                }
                switch($def['type']) {
                    case 'binary':
                        if($permanent && constant('FILE_STORAGE_MODE') == 'FS') {
                            // retrieve unique name  `package/class/field/oid.lang`
                            $path = realpath(EQ_BASEDIR) . '/bin/' . sprintf("%s/%s", str_replace('_', '/', $table_name), $field);
                            foreach($ids as $oid) {
                                $filename = $path . '/' . FSManipulator::getSegmentedPath(sprintf("%011d", $oid));
                                // remove binary for all langs
                                foreach(glob("$filename.*") as $filename) {
                                    if(!unlink($filename)) {
                                        throw new \Exception("cannot_remove_file");
                                    }
                                }
                            }
                        }
                        break;
                    case 'one2many':
                        if(isset($def['foreign_object']) && isset($def['foreign_field'])) {
                            $rel_ids = [];
                            $rel_res = $this->read($class, $ids, $field);
                            if(!is_array($rel_res) || count($rel_res) <= 0) {
                                break;
                            }
                            array_map(function ($item) use($field, &$rel_ids) { $rel_ids = array_merge($rel_ids, $item[$field]);}, $rel_res);
                            // foreign field is many2one
                            $rel_schema = $this->getObjectSchema($def['foreign_object']);
                            // call ondelete method when defined (to allow cascade deletion)
                            if( ($rel_schema[$def['foreign_field']]['ondelete'] ?? false) ) {
                                $call_res = $this->callonce($class, $rel_schema[$def['foreign_field']]['ondelete'], $rel_ids);
                                // for unknown method, check special keywords 'cascade' and 'null'
                                if($call_res < 0) {
                                    switch($rel_schema[$def['foreign_field']]['ondelete']) {
                                        case 'cascade':
                                            $this->delete($def['foreign_object'], $rel_ids, $permanent);
                                            break;
                                        case 'null':
                                            $this->update($def['foreign_object'], $rel_ids, [$def['foreign_field'] => null]);
                                            break;
                                    }
                                }
                            }
                            else {
                                // #memo - if nothing is specified, do nothing, to prevent conflict with `unique` and `required` attributes
                            }
                        }
                        break;
                    case 'many2many':
                        // delete * from $def['rel_table'] where $def['rel_local_key'] in $ids
                        $this->db->deleteRecords(
                            $def['rel_table'],
                            $ids,
                            null,
                            $schema[$field]['rel_local_key']
                        );
                        break;
                }

            }

            // 5) soft or hard delete objects
            if(!$permanent) {
                /** @var \equal\data\adapt\DataAdapterProvider $dap */
                $dap = $this->container->get('adapt');
                /** @var \equal\data\adapt\DataAdapter $adapter */
                $adapter = $dap->get('sql');
                /** @var \equal\auth\AuthenticationManager */
                $auth = $this->container->get('auth');

                $db->setRecords($table_name, $ids, [
                    'deleted'  => $adapter->adaptOut(true, 'boolean'),
                    'modified' => $adapter->adaptOut(time(), 'datetime'),
                    'modifier' => $auth->userId() ?: EQ_ROOT_USER_ID
                ]);
            }
            else {
                $db->deleteRecords($table_name, $ids);

                // remove translations, if any
                $db->deleteRecords(
                        'core_translation',
                        $ids, [
                            [
                                ['object_class', '=', self::getObjectRootClass($class)]
                            ]
                        ],
                        'object_id'
                    );
            }

            // remove objects from cache
            foreach($ids as $oid) {
                unset($this->cache[$table_name][$oid]);
            }

            // 4) call 'onafterdelete' hook
            if(($this->enabled_events & self::EVENTS_CLASS_ONAFTERDELETE) === self::EVENTS_CLASS_ONAFTERDELETE) {
                if(method_exists($class, 'onafterdelete')) {
                    $this->callonce($class, 'onafterdelete', $ids);
                }
            }
        }
        catch(Exception $e) {
            trigger_error("ORM::" . $e->getMessage(), EQ_REPORT_ERROR);
            $this->last_error = $e->getMessage();
            $res = $e->getCode();
        }
        return $res;
    }

    /**
     * Create a recursive copy of an object.
     * Creation and modification timestamps are always reset to the clone creation time.
     * This method does not check unique constraints. If creation fails, it returns an error code.
     *
     * @param   string    $class            Class name of the object to clone.
     * @param   integer   $id               Unique identifier of the object to clone.
     * @param   array     $values           Map of fields to override original object values.
     * @param   string    $lang             Language under which return fields values (only relevant for multilang fields).
     * @param   string    $parent_field     Name of foreign_field from parent to prevent losing relation with new children.
     *
     * @return  int|array  Error code OR resulting associative array.
     */
    // #todo - use same signature than other CRUD
    // #todo - when cloning, all multilang values should be duplicated as well
    public function clone($class, $id, $values=[], $lang=null, $parent_field='') {
        $res = 0;
        $lang = ($lang)?$lang:constant('DEFAULT_LANG');

        try {
            $object = $this->getStaticInstance($class);
            $schema = $object->getSchema();

            // read full object
            $res_r = $this->read($class, $id, array_keys($schema), $lang);

            // if write method generated an error, return error code instead of object id
            if($res_r < 0) {
                throw new Exception('object_not_found', $res_r);
            }

            $original = $res_r[$id];
            $new_values = [];

            // unset relations, identifiers, and audit timestamps that must reflect the clone creation
            foreach($original as $field => $value) {
                $def = $schema[$field];
                if(!in_array($def['type'], ['one2many', 'many2many'])
                    && !in_array($field, ['id', $parent_field, 'created', 'modified'])) {
                    if(isset($values[$field])) {
                        $new_values[$field] = $values[$field];
                    }
                    else {
                        $new_values[$field] = $value;
                    }
                }
            }

            // create new object based on original
            $res_c = $this->create($class, $new_values, $lang);
            if($res_c < 0) {
                throw new Exception('creation_aborted', $res_c);
            }

            // assign result to returned ID
            $res = $res_c;

            // handle cascade cloning
            foreach($schema as $field => $def) {
                if($def['type'] == 'one2many' && isset($def['foreign_object'])) {
                    $rel_schema = $this->getObjectSchema($def['foreign_object']);
                    $rel_ids = $original[$field];
                    $new_rel_ids = [];

                    if(isset($rel_schema[$def['foreign_field']]) ) {
                        foreach($rel_ids as $oid) {
                            // perform cascade cloning (clone target objects)
                            $res_c = $this->clone($def['foreign_object'], $oid, [], $lang, $def['foreign_field']);
                            if($res_c > 0) {
                                $new_rel_ids[] = $res_c;
                            }
                        }
                        // set current clone as target for the relation
                        $rel_values = [ $def['foreign_field'] => $res ];
                        if(isset($values['creator'])) {
                            $rel_values['creator'] = $values['creator'];
                        }
                        $this->update($def['foreign_object'], $new_rel_ids, $rel_values, $lang);
                    }
                }
            }

            // call 'onclone' hook
            $this->callonce($class, 'onclone', (array) $id, [], $lang, ['ids']);

        }
        catch(Exception $e) {
            trigger_error("ORM::".$e->getMessage(), EQ_REPORT_ERROR);
            $this->last_error = $e->getMessage();
            $res = $e->getCode();
        }
        return $res;
    }

    /**
     * Increment the field of an object by a given increment (integer value).
     *
     * note : This nomenclature is preferred because it has a recognized semantics and equivalence in many programming languages.
     *
     * @param   string          $class            Class name of the object to clone.
     * @param   array|integer   $ids              Array of ids of the objects to update.
     * @param   string          $field            Name of the field to increment (must have a numeric type).
     * @param   integer         $increment        Value by witch increment the field (positive or negative).
     *
     * @return  int|array Returns an array of updated ids, or an error identifier in case an error occurred.
     */
    public function fetchAndAdd($class, $ids, $field, $increment) {
        $result = [];

        try {
            // get DB handler (init DB connection if necessary)
            $db = $this->getDbHandler();
            // get static instance (checks that given class exists)
            $object = $this->getStaticInstance($class);
            // retrieve schema
            $schema = $object->getSchema();
            $lang = constant('DEFAULT_LANG');
            // make sure that the targeted field exists and has a numeric type
            if(!isset($schema[$field])) {
                throw new Exception('unknown_field', EQ_ERROR_INVALID_PARAM);
            }
            if(!in_array($schema[$field]['type'], ['integer', 'float'])) {
                throw new Exception('non_numeric_field', EQ_ERROR_INVALID_PARAM);
            }
            $table_name = $this->getObjectTableName($class);
            $ids = $this->filterExistingIdentifiers($class, $ids);
            if(empty($ids)) {
                return $result;
            }
            // increment the field as an atomic operation
            $res = $db->incRecords($table_name, (array) $ids, $field, $increment);
            while($row = $db->fetchArray($res)) {
                // maintain ids order provided by the SQL sort
                $result[$row['id']] = $row[$field];
                $this->cache[$table_name][$row['id']][$lang][$field] = $row[$field] + $increment;
            }
        }
        catch(Exception $e) {
            trigger_error("ORM::".$e->getMessage(), EQ_REPORT_WARNING);
            $this->last_error = $e->getMessage();
            $result = $e->getCode();
        }
        return $result;
    }

    /**
     * Returns applicable transitions based on a list of updated fields, according to the dependencies defined in the related workflow descriptors.
     * If no workflow is defined for the given class, an empty array is returned.
     *
     * @param string    $class
     * @param int[]     $id         Identifier of the object for which applicable transitions are requested (transitions depend on individual status).
     * @param string[]  $fields     List of field names.
     * @return array    Returns a list of transition names (id) that must be tested in case one or more fields amongst the $fields array is updated.
     */
    private function getTransitionCandidates($class, $id, $fields) {
        /** @var array */
        $res = [];
        $model = $this->getStaticInstance($class);
        $schema = $model->getSchema();
        if(!isset($schema['status'])) {
            return $res;
        }
        $workflow = $model->getWorkflow();
        $objects = $this->read($class, (array) $id, ['status']);
        if(is_array($objects) && count($objects)) {
            $object = reset($objects);
            if(isset($object['status']) && isset($workflow[$object['status']]) && isset($workflow[$object['status']]['transitions'])) {
                foreach($workflow[$object['status']]['transitions'] as $t_name => $t_descr) {
                    if(isset($t_descr['watch']) && count(array_intersect($fields, $t_descr['watch'])) > 0 ) {
                        $res[] = $t_name;
                    }
                }
            }
        }
        return $res;
    }

    /**
     * Removes objects already matching the target status of a transition.
     * Invalid candidates are preserved so that canTransition() can report the existing errors.
     *
     * @param   string  $class          Class name of the objects to filter.
     * @param   int[]   $ids            Object identifiers to filter.
     * @param   string  $transition     Name of the requested workflow transition.
     *
     * @return  int[]                   Identifiers of objects that still require a transition.
     */
    private function filterTransitionCandidateIds($class, $ids, $transition) {
        $model = $this->getStaticInstance($class);
        $schema = $model->getSchema();
        if(!isset($schema['status'])) {
            return $ids;
        }

        $workflow = $model->getWorkflow();
        $objects = $this->read($class, $ids, ['status']);
        $target_statuses = [];
        foreach($workflow as $state) {
            if(isset($state['transitions'][$transition]['status'])) {
                $target_statuses[] = $state['transitions'][$transition]['status'];
            }
        }
        $res = [];

        foreach($ids as $id) {
            if(!isset($objects[$id]) || !isset($objects[$id]['status'])) {
                $res[] = $id;
                continue;
            }

            $status = $objects[$id]['status'];
            $transition_descriptor = $workflow[$status]['transitions'][$transition] ?? null;
            $is_noop = isset($transition_descriptor)
                ? (($transition_descriptor['status'] ?? null) === $status)
                : in_array($status, $target_statuses, true);
            if(!$is_noop) {
                $res[] = $id;
            }
        }

        return $res;
    }

    /**
     * Checks whether a workflow transition can be applied to all targeted objects.
     *
     * This method is the preflight guard for ObjectManager::transition(): it validates
     * that every object has a current status, that the requested transition exists from
     * that status, and that the transition domain and policies are satisfied.
     *
     * Workflow policies should cover the business preconditions required by hooks.
     *
     * @param   string  $class          Class name of the objects to test.
     * @param   array   $ids            Array of object identifiers.
     * @param   string  $transition     Name of the requested workflow transition.
     *
     * @return  array                   Empty array when the transition can be applied;
     *                                  otherwise a map of blocking errors.
     */
    public function canTransition($class, $ids, $transition) {
        $res = [];
        $model = $this->getStaticInstance($class);
        $schema = $model->getSchema();
        // ignore models that do not have a status field
        if(!isset($schema['status'])) {
            trigger_error("ORM::invalid transition request on entity '$class' without status field.", EQ_REPORT_WARNING);
            return $res;
        }
        $workflow = $model->getWorkflow();
        $objects = $this->read($class, $ids, ['status']);
        foreach($objects as $id => $object) {
            // ignore faulty objects
            if(!isset($object['status'])) {
                $res = ['invalid_object' => "Object [ {$class} - {$id}] is missing a status value."];
                break;
            }
            $match = false;
            if(isset($workflow[$object['status']]) && isset($workflow[$object['status']]['transitions'])) {
                foreach($workflow[$object['status']]['transitions'] as $t_name => $t_descr) {
                    if($t_name == $transition) {
                        $match = true;
                        if(isset($t_descr['domain'])) {
                            $domain = new Domain($t_descr['domain']);
                            $fields = $domain->extractFields();
                            $data = $this->read($class, $id, $fields);
                            $object = reset($data);
                            if(!$domain->evaluate($object->toArray())) {
                                $res = ['broken_constraint' => "Object state does not comply with the constraints of transition '$transition'."];
                                break 2;
                            }
                        }
                        if(isset($t_descr['policies'])) {
                            $access = $this->container->get('access');
                            foreach($t_descr['policies'] as $policy) {
                                $inconsistencies = $access->isCompliant($policy, $class, $ids);
                                if(count($inconsistencies)) {
                                    $res[$policy] = $inconsistencies;
                                    break 2;
                                }
                            }
                        }
                        break;
                    }
                }
            }
            if(!$match) {
                $res = ['invalid_transition' => "No transition '$transition' from status '{$object['status']}' defined in {$class} workflow."];
                break;
            }
        }
        return $res;
    }

    /**
     * Attempts to apply a specific transition to a series of objects.
     * If no workflow is defined, the call is ignored (no action is taken).
     * If there is no match or if there are some conditions on the transition that are not met, it returns an error code.
     *
     * @param   string      $class            Class name of the objects to transition.
     * @param   array       $ids              Array of ids of the objects to transition.
     * @param   string      $transition       Name of the requested workflow transition (signal).
     * @param   boolean     $strict           Whether objects already matching the target status must preserve the existing error behavior.
     *
     * @return  array       Blocking policy errors, or an empty array on success.
     * @throws  \Throwable If execution of the transition fails.
     */
    public function transition($class, $ids, $transition, $strict=false) {
        if(!$strict) {
            $ids = $this->filterTransitionCandidateIds($class, $ids, $transition);
            if(!count($ids)) {
                return [];
            }
        }
        /** @var array */
        $res = $this->canTransition($class, $ids, $transition);
        if(count($res)) {
            // stop upon errors (all-or-nothing behavior)
            return $res;
        }
        $res = [];
        $table_name = $this->getObjectTableName($class);
        $model = $this->getStaticInstance($class);
        $workflow = $model->getWorkflow();
        $lang = constant('DEFAULT_LANG');
        // read status field for retrieved objects
        $objects = $this->read($class, $ids, ['status']);
        $has_own_transaction = !$this->transition_transaction_active;
        if($has_own_transaction) {
            // A transaction opened outside the ORM cannot be managed safely here.
            $this->getDbHandler()->beginTransaction();
            $this->transition_transaction_active = true;
            $this->transition_error = null;
        }
        try {
            foreach($objects as $id => $object) {
                // reaching this part means all objects have a status and a workflow in which given transition is defined and valid for requested mutation
                $t_descr = $workflow[$object['status']]['transitions'][$transition];
                // if a 'onbefore' method is defined for applied transition, call it
                if(isset($t_descr['onbefore'])) {
                    $this->callonce($class, $t_descr['onbefore'], $id);
                }
                // status field is always writeable and non-multilang
                $this->cache[$table_name][$id][$lang]['status'] = $t_descr['status'];
                // commit status change (do not call `update()` to prevent any check)
                $this->store($class, (array) $id, ['status'], $lang);
                // if a 'onafter' method is defined for applied transition, call it
                if(isset($t_descr['onafter'])) {
                    $this->callonce($class, $t_descr['onafter'], $id);
                }
            }
            if($has_own_transaction) {
                if($this->transition_error !== null) {
                    throw $this->transition_error;
                }
                $this->db->commitTransaction();
            }
        }
        catch(\Throwable $e) {
            if(!$has_own_transaction) {
                $this->transition_error = $this->transition_error ?? $e;
                throw $e;
            }
            $this->db->rollbackTransaction();
            // Hooks may have changed any cached object, not just the transition targets.
            $this->cache = [];
            throw $e;
        }
        finally {
            if($has_own_transaction) {
                $this->transition_transaction_active = false;
                $this->transition_error = null;
            }
        }
        return $res;
    }

    /**
     * Search for the objects that comply with the domain (series of criteria).
     *
     * The domain syntax is : array( array( array(operand, operator, operand)[, array(operand, operator, operand) [, ...]]) [, array( array(operand, operator, operand)[, array(operand, operator, operand) [, ...]])])
     * Array of several series of clauses joined by logical ANDs themselves joined by logical ORs : disjunctions of conjunctions
     * i.e.: (clause[, AND clause [, AND ...]]) [ OR (clause[, AND clause [, AND ...]]) [ OR ...]]
     *
     * Accepted operators are : '=', '<', '>',' <=', '>=', '<>', 'like' (case-sensitive), 'ilike' (case-insensitive), 'in', 'contains'
     * Example : array( array( array('title', 'like', '%foo%'), array('id', 'in', array(1,2,18)) ) )
     *
     * @param   string     $class       Class of the objects to search for.
     * @param   array      $domain      Domain (disjunction of conjunctions) defining the criteria the objects have to match.
     * @param   array      $sort        Associative array mapping fields and orders on which result have to be sorted.
     * @param   string     $start       The offset at which to start the segment of the list of matching objects.
     * @param   string     $limit       The maximum number of results/identifiers to return.
     *
     * @return  integer|array   Returns an array of matching objects ids sorted according to the $sort param, or a negative integer in case of error.
     */
    public function search($class, $domain=null, $sort=['id' => 'asc'], $start='0', $limit='0', $lang=null) {
        $result = [];
        $lang = ($lang) ? $lang : constant('DEFAULT_LANG');

        try {
            // get DB handler (init DB connection if necessary)
            $db = $this->getDbHandler();

            if(empty($sort)) {
                throw new Exception("sorting_order_cannot_be_empty", EQ_ERROR_MISSING_PARAM);
            }

            // check and fix domain format
            if($domain && !is_array($domain)) {
                throw new Exception("given_domain_must_be_array", EQ_ERROR_INVALID_PARAM);
            }
            elseif($domain) {
                // valid format : [[['field', 'operator', 'value']]]
                // accepted shortcuts: [['field', 'operator', 'value']], ['field', 'operator', 'value']
                if( !is_array($domain[0]) ) {
                    $domain = array(array($domain));
                }
                elseif( isset($domain[0][0]) && !is_array($domain[0][0]) ) {
                    $domain = array($domain);
                }
            }

            $conditions = [[]];
            // join conditions that have to be additionally applied to all clauses
            $join_conditions = [];
            $tables = [];

            $table_name = $this->getObjectTableName($class);

            // use nested closure to store original table names and return corresponding aliases
            $add_table = function ($table_name, $force_new=false) use (&$tables) {
                if(!$force_new && in_array($table_name, $tables)) {
                    return array_search($table_name, $tables);
                }
                $table_alias = 't'.count($tables);
                $tables[$table_alias] = $table_name;
                return $table_alias;
            };

            $schema = $this->getObjectSchema($class);
            $table_alias = $add_table($table_name);

            // first pass : build conditions and the tables names arrays
            if(!empty($domain) && !empty($domain[0]) && !empty($domain[0][0])) { // domain structure is correct and contains at least one condition

                // we check, for each clause, if it's about a "special field"
                $special_fields = Model::getSpecialColumns();

                for($j = 0, $max_j = count($domain); $j < $max_j; ++$j) {
                    // #todo : join conditions should be set at clause level (but at some history point it was set at domain level) - to confirm
                    $join_conditions = [];

                    for($i = 0, $max_i = count($domain[$j]); $i < $max_i; ++$i) {
                        if(!isset($domain[$j][$i]) || !is_array($domain[$j][$i])) {
                            throw new Exception("malformed_domain", EQ_ERROR_INVALID_PARAM);
                        }
                        if(!isset($domain[$j][$i][0]) || !isset($domain[$j][$i][1])) {
                            // "invalid domain, a mandatory attribute is missing"
                            throw new Exception("invalid_domain", EQ_ERROR_INVALID_PARAM);
                        }
                        $field    = $domain[$j][$i][0];
                        $value    = (isset($domain[$j][$i][2])) ? $domain[$j][$i][2] : null;
                        $operator = strtolower($domain[$j][$i][1]);

                        // force operator 'is' for null values
                        if(is_null($value) || $value === 'null') {
                            if( $operator == '=') {
                                $operator = 'is';
                            }
                            elseif( $operator == '<>') {
                                $operator = 'is not';
                            }
                        }

                        // check field validity
                        if(!in_array($field, array_keys($schema))) {
                            // "invalid domain, unknown field '$field' for object '$class'"
                            throw new Exception('invalid_domain', EQ_ERROR_INVALID_PARAM);
                        }
                        // get final target field
                        while($schema[$field]['type'] == 'alias') {
                            $field = $schema[$field]['alias'];
                            if(!in_array($field, array_keys($schema))) {
                                // "invalid schema, unknown field '$field' for object '$class'"
                                throw new Exception('invalid_schema', EQ_ERROR_INVALID_PARAM);
                            }
                        }
                        // get final type
                        $type = $schema[$field]['type'];
                        if($type == 'computed') {
                            if(!isset($schema[$field]['result_type'])) {
                                // "invalid schema, missing result_type for field '$field' of object '$class'"
                                throw new Exception('invalid_schema', EQ_ERROR_INVALID_PARAM);
                            }
                            $type = $schema[$field]['result_type'];
                        }
                        // check the validity of the field name and the operator
                        if(!self::checkFieldAttributes(self::$mandatory_attributes, $schema, $field)) {
                            // "missing at least one mandatory parameter for field '$field' of class '$class'"
                            throw new Exception('missing_mandatory_attribute', EQ_ERROR_INVALID_CONFIG);
                        }
                        if(!in_array($operator, self::$valid_operators[$type])) {
                            // "invalid domain, unknown operator '$operator' for field '$field' of type '{$schema[$field]['type']}' (result type: $type) in object '$class'"
                            throw new Exception('invalid_domain_unknown_operator', EQ_ERROR_INVALID_PARAM);
                        }

                        if(isset($schema[$field]['usage'])) {
                            $field_usage = (new Field($schema[$field], $field))->getUsage();
                            $is_null_check = in_array($operator, ['is', 'is not'], true)
                                && (is_null($value) || $value === 'null');
                            if($field_usage->getType() === 'secret' && !$is_null_check) {
                                throw new Exception('secret_field_search_not_supported', EQ_ERROR_INVALID_PARAM);
                            }
                        }

                        // remember special fields involved in the domain (by removing them from the special_fields list)
                        if(isset($special_fields[$field])) {
                            unset($special_fields[$field]);
                        }

                        // note: we don't test user permissions on foreign objects here
                        switch($type) {
                            case 'many2one':
                                // use operator '=' instead of 'contains' (which is not sql standard)
                                if($operator == 'contains') {
                                    $operator = '=';
                                }
                                $field = $table_alias.'.'.$field;
                                break;
                            case 'one2many':
                                // add foreign table to sql query
                                $foreign_class = $schema[$field]['foreign_object'];
                                $foreign_table_name = $this->getObjectTableName($foreign_class);
                                $foreign_table_alias = $add_table($foreign_table_name, $foreign_table_name === $table_name);
                                // add the join condition
                                $join_conditions[] = array($foreign_table_alias.'.'.$schema[$field]['foreign_field'], '=', '`'.$table_alias.'`.`id`');
                                $foreign_model_scope = $this->getObjectModelScope($foreign_class);
                                if(!is_null($foreign_model_scope)) {
                                    $join_conditions[] = [$foreign_table_alias.'.model', '=', $foreign_model_scope];
                                }
                                // as comparison field, use foreign table's 'foreign_key' if any, 'id' otherwise
                                if(isset($schema[$field]['foreign_key'])) {
                                    $field = $foreign_table_alias.'.'.$schema[$field]['foreign_key'];
                                }
                                else {
                                    $field = $foreign_table_alias.'.id';
                                }
                                // use operator 'in' instead of 'contains' (which is not sql standard)
                                if($operator == 'contains') {
                                    $operator = 'in';
                                }
                                break;
                            case 'many2many':
                                // add related table to sql query
                                $rel_table_alias = $add_table($schema[$field]['rel_table']);
                                // if the relation points out to objects of the same class
                                if($schema[$field]['foreign_object'] == $class) {
                                    // add the join condition on 'rel_foreign_key'
                                    $join_conditions[] = array($table_alias.'.id', '=', '`'.$rel_table_alias.'`.`'.$schema[$field]['rel_foreign_key'].'`');
                                    // use 'rel_local_key' column as comparison field
                                    $field = $rel_table_alias.'.'.$schema[$field]['rel_local_key'];
                                }
                                else {
                                    // add the join condition on 'rel_local_key'
                                    $join_conditions[] = array($table_alias.'.id', '=', '`'.$rel_table_alias.'`.`'.$schema[$field]['rel_local_key'].'`');
                                    // use 'rel_foreign_key' column as comparison field
                                    $field = $rel_table_alias.'.'.$schema[$field]['rel_foreign_key'];
                                }
                                // use operator 'in' instead of 'contains' (which is not sql standard)
                                if($operator == 'contains') {
                                    $operator = 'in';
                                }
                                break;
                            default:
                                // adapt value
                                if(!is_array($value)) {
                                    /** @var \equal\data\adapt\DataAdapterProvider */
                                    $dap = $this->container->get('adapt');
                                    /** @var \equal\data\adapt\DataAdapter */
                                    $adapterSql = $dap->get('sql');
                                    /** @var \equal\data\adapt\DataAdapter */
                                    $adapterJson = $dap->get('json');
                                    $f = new Field($schema[$field], $field);
                                    // #todo - json to php conversion should be done elsewhere (at this stage, we should be dealing with PHP values only)
                                    // 2023-04 - do we still need this ?
                                    $value = $adapterJson->adaptIn($value, $f->getUsage());
                                    // adapt value to SQL
                                    $value = $adapterSql->adaptOut($value, $f->getUsage());
                                }
                                // add some conditions if field is multilang (and the search is made on another language than the default one)
                                if($lang != constant('DEFAULT_LANG') && isset($schema[$field]['multilang']) && $schema[$field]['multilang']) {
                                    $translation_table_alias = $add_table('core_translation');
                                    // add join conditions
                                    $conditions[$j][] = [$table_alias.'.id', '=', '`'.$translation_table_alias.'.object_id`'];
                                    $conditions[$j][] = [$translation_table_alias.'.object_class', '=', self::getObjectRootClass($class)];
                                    $conditions[$j][] = [$translation_table_alias.'.object_field', '=', $field];
                                    $conditions[$j][] = [$translation_table_alias.'.language', '=', $lang];
                                    $field = $translation_table_alias.'.value';
                                }
                                // simple fields always match table fields
                                else {
                                    $field = $table_alias.'.'.$field;
                                }
                                break;
                        }
                        // handle particular cases involving arrays
                        if( in_array($operator, ['in', 'not in']) ) {
                            $value = is_array($value) ? $value : ($value === null ? [] : [$value]);
                            if(!count($value)) {
                                // `not in []` is always true (skip condition)
                                if($operator === 'not in') {
                                    continue;
                                }
                                // `in []` must match nothing (keep SQL valid with a sentinel impossible value)
                                $value = ['0'];
                            }
                        }
                        $conditions[$j][] = [$field, $operator, $value];
                    }
                    // search only among non-draft and non-deleted records
                    // (unless at least one clause was related to those fields - and consequently corresponding key in array $special_fields has been unset in the code above)
                    if(isset($special_fields['state'])) {
                        $conditions[$j][] = [$table_alias.'.state', '=', 'instance'];
                    }
                    if(isset($special_fields['deleted'])) {
                        $conditions[$j][] = [$table_alias.'.deleted', '=', '0'];
                    }
                    // add join conditions to current clause
                    foreach($join_conditions as $join_condition) {
                        $conditions[$j][] = $join_condition;
                    }
                }
                /*
                // #todo - confirm (see above)
                // add joins conditions to all clauses
                foreach($conditions as $i => $condition) {
                    foreach($join_conditions as $join_condition) {
                        $conditions[$i][] = $join_condition;
                    }
                }
                */

            }
            else { // no domain is specified
                // search only amongst non-draft and non-deleted records
                $conditions[0][] = [$table_alias.'.state', '=', 'instance'];
                $conditions[0][] = [$table_alias.'.deleted', '=', '0'];
            }

            // Model discrimination is structural: apply it to every OR branch so
            // no caller-provided domain can widen the logical model scope.
            $model_scope = $this->getObjectModelScope($class);
            if(!is_null($model_scope)) {
                $model_condition = [$table_alias.'.model', '=', $model_scope];
                foreach($conditions as &$condition_clause) {
                    if(!in_array($model_condition, $condition_clause, true)) {
                        $condition_clause[] = $model_condition;
                    }
                }
                unset($condition_clause);
            }

            // second pass : fetch the ids of matching objects
            $select_fields = array($table_alias.'.id');
            $order_table_alias = $table_alias;
            // build the ordering clause
            $order_clause = [];
            if(!is_array($sort)) {
                $sort = (array) $sort;
            }

            // if invalid order field is given, fallback to 'id'
            foreach($sort as $sort_field => $sort_order) {
                $sort_order = strtolower(trim((string) $sort_order));
                if(!in_array($sort_order, ['asc', 'desc'], true)) {
                    $sort_order = 'asc';
                }
                if(!isset($schema[$sort_field]) || ( $schema[$sort_field]['type'] == 'computed' && (!isset($schema[$sort_field]['store']) || !$schema[$sort_field]['store']) )) {
                    trigger_error("ORM::invalid order field '$sort_field' for class '$class'", EQ_REPORT_WARNING);
                    // $order = 'id';
                    $sort_field = 'id';
                    $sort_order = 'asc';
                }
                while($schema[$sort_field]['type'] == 'alias') {
                    $sort_field = $schema[$sort_field]['alias'];
                }
                // we might need to request more than the id field (for example, for sorting purpose)
                if($lang != constant('DEFAULT_LANG') && isset($schema[$sort_field]['multilang']) && $schema[$sort_field]['multilang']) {
                    $translation_table_alias = $add_table('core_translation', true);
                    foreach($conditions as &$condition_clause) {
                        $condition_clause[] = [$table_alias.'.id', '=', '`'.$translation_table_alias.'.object_id`'];
                        $condition_clause[] = [$translation_table_alias.'.object_class', '=', self::getObjectRootClass($class)];
                        $condition_clause[] = [$translation_table_alias.'.object_field', '=', $sort_field];
                        $condition_clause[] = [$translation_table_alias.'.language', '=', $lang];
                    }
                    unset($condition_clause);
                    $select_fields[] = $translation_table_alias.'.value';
                    $order_table_alias = $translation_table_alias;
                    $sort_field = 'value';
                }
                elseif($sort_field != 'id') {
                    // check the type of the field used for sorting : if it is a many2one, add the related table and use the field `name` instead of the id value
                    if($schema[$sort_field]['type'] == 'many2one' || (isset($schema[$sort_field]['result_type']) && $schema[$sort_field]['result_type'] == 'many2one') ) {
                        $related_table = $this->getObjectTableName($schema[$sort_field]['foreign_object']);
                        $related_table_alias = $add_table($related_table);
                        $related_schema = $this->getObjectSchema($schema[$sort_field]['foreign_object']);
                        // #todo - shouldn't this condition be added to all clauses?
                        $conditions[0][] = array($table_alias.'.'.$sort_field, '=', '`'.$related_table_alias.'.id'.'`');
                        $order_table_alias = $related_table_alias;
                        $sort_field = 'name';
                        while($related_schema[$sort_field]['type'] == 'alias') {
                            $sort_field = $related_schema[$sort_field]['alias'];
                        }
                        $select_fields[] = $related_table_alias.'.'.$sort_field;
                    }
                    else {
                        $order_table_alias = $table_alias;
                        $select_fields[] = $table_alias.'.'.$sort_field;
                    }
                }
                $order_clause[$order_table_alias.'.'.$sort_field] = $sort_order;
            }
            // make sure id field is amongst the sort fields
            if(!in_array('id', array_keys($sort))) {
                $order_clause[$table_alias.'.id'] = 'ASC';
            }
            // get the matching records by generating the resulting SQL query
            $res = $db->getRecords($tables, $select_fields, null, $conditions, $table_alias.'.id', $order_clause, $start, $limit);
            while ($row = $db->fetchArray($res)) {
                // maintain ids order provided by the SQL sort
                $result[] = $row['id'];
            }
            // remove duplicates, if any
            $result = array_unique($result);
        }
        catch(Exception $e) {
            trigger_error("ORM::" . $e->getMessage(), EQ_REPORT_ERROR);
            $this->last_error = $e->getMessage();
            $result = $e->getCode();
        }
        return $result;
    }
}
