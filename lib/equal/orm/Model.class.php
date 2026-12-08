<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\orm;

use core\setting\Setting;
use equal\services\Container;

/**
 * Root Model for all Object definitions.
 * This class holds the description of an object along with the values of the currently loaded/assigned fields.
 *
 * List of static methods for building new Collection objects (accessed through magic methods via `__callStatic()`):
 * @method static \equal\orm\Collection id(int $id) Create a new Collection with a single object matching a given identifier.
 * @method static \equal\orm\Collection ids(int[] $ids=[]) Create a new Collection by using a list of objects identifiers.
 * @method static \equal\orm\Collection search(array $domain=[], array $params=[], string $lang=null) Create a new Collection by filtering existing objects with a given domain.
 * @method static \equal\orm\Collection create(mixed[] $values=null, $lang=null) Create a new Collection by creating a new object assigned with the given values.
 * @method static \equal\orm\Collection draft(mixed[] $values = null, $lang = null) Create a new Collection by creation a new draft object assigned with the given values.
 *
 * List of static methods with variable parameters:
 * (These are magic methods to allow dynamic signature and prevent PHP strict errors & aot warnings.)
 *
 * 1) Deprecated `can...()` compatibility guards:
 * New code must declare the corresponding rules in getOperationPolicies().
 * @method static array canread(mixed ...$params)   Legacy READ guard. Deprecated: declare EQ_R_READ in getOperationPolicies().
 * @method static array cancreate(mixed ...$params) Legacy CREATE guard. Deprecated: declare EQ_R_CREATE in getOperationPolicies().
 * @method static array canupdate(mixed ...$params) Legacy UPDATE guard. Deprecated: declare EQ_R_UPDATE in getOperationPolicies().
 * @method static array candelete(mixed ...$params) Legacy DELETE guard. Deprecated: declare EQ_R_DELETE in getOperationPolicies().
 * @method static array canclone(mixed ...$params)  Legacy clone guard. Deprecated: declare EQ_R_READ for the source, and EQ_R_CREATE plus EQ_R_UPDATE for the target class, in getOperationPolicies().
 *
 * 2) `on...()` methods - event handlers:
 * @method static array onchange(mixed ...$params)      Hook invoked by UI for single object values change. Returns an associative array mapping fields with new (virtual) values to be set in UI (not saved yet).
 * @method static void oncreate(mixed ...$params)       Hook invoked AFTER object creation, including creation in the draft state.
 * @method static void onaftercreate(mixed ...$params)  Hook invoked AFTER oncreate.
 *                                                       An update without an explicit state from either creation hook can instantiate a draft; prefer write(), or read and preserve the current state when update callbacks are required.
 * @method static void onafterinstantiate(mixed ...$params) Hook invoked after an object reaches the instance state, including during direct creation.
 * @method static void onbeforeupdate(mixed ...$params) Hook invoked BEFORE object update for performing object-specific additional operations.
 * @method static void onupdate(mixed ...$params)       Alias of onbeforeupdate.
 * @method static void onafterupdate(mixed ...$params)  Hook invoked AFTER object update for performing object-specific additional operations.
 * @method static void onbeforedelete(mixed ...$params) Hook invoked BEFORE object deletion for performing object-specific additional operations.
 * @method static void ondelete(mixed ...$params)       Alias of onbeforedelete.
 * @method static void onafterdelete(mixed ...$params)  Hook invoked AFTER object deletion for performing object-specific additional operations.
 * @method static void onclone(mixed ...$params)        Hook invoked AFTER object cloning for performing object-specific additional operations.
 *
 * Possible params (handled by dependency injection):
 * - Collection                         $self       Collection holding a series of objects of current class.
 * - array                              $ids        List of objects identifiers in current collection.
 * - array                              $event      Associative array holding changed fields as keys, and their related new values.
 * - array                              $values     Copy of the current (partial) state of the object.
 * - string                             $lang       Lang ISO code, falls back to DEFAULT_LANG.
 * - equal\orm\ObjectManager            $orm        Instance of ObjectManager service.
 * - equal\access\AccessController      $access     Instance of AccessController service.
 * - equal\auth\AuthenticationManager   $auth       Instance of AuthenticationManager service.
 * - equal\php\Context                  $context    Instance of Context service.
 * - equal\error\Reporter               $reporter   Instance of error Reporter service.
 * - equal\data\DataAdapter             $adapt      Instance of DataAdapter service.
 */
class Model implements \ArrayAccess, \Iterator {

    /**
     * Complete object schema: an associative array mapping fields names with their definition.
     * Schema is the concatenation of special-columns and custom-defined columns.
     * @var array
     */
    private $schema;

    /**
     * Associative array holing Field instances defined in the model.
     *
     * @var Field[]
     */
    private $fields;

    /**
     * Associative array mapping fields with their value.
     *
     * @var array
     */
    private $values;


    /**
     * Constructor: initializes members vars and set fields to values, if given.
     *
     */
    public final function __construct($values=[]) {
        $this->values = [];
        $this->fields = [];
        $this->schema = [];

        $called_class = get_called_class();

        // build the schema based on current class and ancestors
        $this->buildSchema();


        // inject dependencies (constants)
        if(method_exists($called_class, 'constants')) {
            $constants = $called_class::constants();
            foreach($constants as $name) {
                if(\config\defined($name) && !defined($name)) {
                    \config\export($name);
                }
                if(!defined($name)) {
                    throw new \Exception("Requested constant {$name} is missing from configuration", EQ_ERROR_INVALID_CONFIG);
                }
            }
        }

        // set fields to default values
        $this->setDefaults($values);
    }

    private function buildSchema() {
        $class_name = get_called_class();
        $entity = new Entity($class_name);
        $package_name = $entity->getPackageName();
        $parent_class = get_parent_class($class_name);
        $parents_classes = [$class_name];
        while($parent_class != __CLASS__) {
            array_unshift($parents_classes, $parent_class);
            $parent_class = get_parent_class($parent_class);
        }
        // build schema by piling up the getColumns methods from oldest ancestor to called class
        $map_fields = self::getSpecialColumns();
        foreach($parents_classes as $class) {
            $map_fields = array_merge($map_fields, (array) call_user_func_array([$class, 'getColumns'], []));
        }
        // make sure that a field 'name' is always defined
        if(!isset($map_fields['name'])) {
            // if no field 'name' is defined, fall back to 'id' field
            $map_fields['name'] = ['type' => 'alias', 'alias' => 'id'];
        }

        // get default values, set fields for default language, and mark fields as modified
        foreach($map_fields as $field => $descriptor) {
            // init related field instance
            $f = new Field($descriptor, $field, $class_name, $package_name);
            $this->fields[$field] = $f;
            $this->schema[$field] = $f->getDescriptor();
        }
    }

    private function setDefaults($values=[]) {
        $container = Container::getInstance();
        $orm = $container->get('orm');
        $defaults = $this->getDefaults();
        $setting_defaults = $this->getSettingDefaults();
        // reset fields values
        $this->values = [];
        $fields = array_keys($this->schema);
        // get default values, set fields for default language, and mark fields as modified
        foreach($fields as $field) {
            // init related field instance
            if(isset($values[$field])) {
                $this->values[$field] = $values[$field];
            }
            elseif(isset($defaults[$field])) {
                if(is_callable($defaults[$field])) {
                    // either a php function (or a function from the global scope) or a closure object
                    if(is_object($defaults[$field])) {
                        // default is a closure
                        $this->values[$field] = $defaults[$field]($values);
                    }
                    else {
                        // do not call since there is an ambiguity with scalar (e.g. 'time')
                        $this->values[$field] = $defaults[$field];
                    }
                }
                elseif(is_string($defaults[$field]) && method_exists($this->getType(), $defaults[$field])) {
                    // default is a method of the class (or parents')
                    $this->values[$field] = $orm->callonce($this->getType(), $defaults[$field], [], $values);
                }
                elseif($defaults[$field] === 'defaultFromSetting') {
                    $class_name = get_called_class();

                    // create the setting code prefix
                    // @example "core\alert\MessageModel" --> alert.message_model

                    // split parts into an array
                    $parts = explode('\\', $class_name);
                    $package = array_shift($parts);

                    // use dots instead of backslashes
                    $class_name = implode('.', $parts);
                    // convert PascalCase to snake_case
                    $class_name_prefix = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $class_name));

                    $default = Setting::get_value(
                            $package,
                            'default',
                            "$class_name_prefix.$field",
                            $setting_defaults[$field] ?? null
                        );

                    if(!is_null($default)) {
                        $this->values[$field] = $default;
                    }
                }
                else {
                    // default is a scalar value
                    $this->values[$field] = $defaults[$field];
                }
            }
        }
    }

    public function toArray() {
        return $this->values;
    }

    /**
     * Magic properties
     */
    public function __get($field) {
        return $this->values[$field];
    }

    public function __set($field, $value) {
        $this->values[$field] = $value;
    }

    /**
     * ArrayAccess methods
     */
    public function offsetSet($field, $value): void {
        if (!is_null($field)) {
            $this->values[$field] = $value;
            // #memo - properties should remain virtual (we cannot intercept direct value assignation)
        }
    }

    public function offsetExists($field): bool {
        return isset($this->values[$field]);
    }

    public function offsetUnset($field): void {
        if(isset($this->values[$field])) {
            unset($this->values[$field]);
        }
    }

    public function offsetGet($field): mixed {
        /*
        // #todo
        if(!isset($this->schema[$field])) {
            throw new \Exception('unknown_field', EQ_ERROR_INVALID_PARAM);
        }
        if(!array_key_exists($field, $this->values)) {
            throw new \Exception('field_not_loaded', EQ_ERROR_INVALID_PARAM);
        }
        */
        return isset($this->values[$field]) ? $this->values[$field] : null;
    }

    /**
     * Iterator methods
     */
    public function rewind(): void {
        reset($this->values);
    }

    public function current(): mixed {
        return current($this->values);
    }

    public function key(): string {
        return key($this->values);
    }

    public function next(): void {
        next($this->values);
    }

    public function valid(): bool {
        $key = key($this->values);
        $res = ($key !== null && $key !== false);
        return $res;
    }

    /**
     * Returns a list of constant names that the entity expects to be available.
     * This method must be overridden by children classes.
     *
     * @return array
     */
    public static function constants() {
        return [];
    }

    /**
     * Return the static part of the schema (common to all objects).
     * #memo - 'name' field is set in constructor if not defined in getColumns method
     *
     * @return array        Returns an associative array of the mandatory (system) fields.
     */
    public final static function getSpecialColumns() {
        $special_columns = [
            'id' => [
                'type'              => 'integer',
                'readonly'          => true
            ],
            'model' => [
                'type'              => 'string',
                'usage'             => 'text/plain:200',
                'readonly'          => true,
                'default'           => static::getModelScope() ?? static::getModelClass()
            ],
            'creator' => [
                'type'              => 'many2one',
                'foreign_object'    => 'core\User',
                'default'           => EQ_ROOT_USER_ID
            ],
            'created' => [
                'type'              => 'datetime',
                'default'           => fn() => time(),
                'readonly'          => true
            ],
            'modifier' => [
                'type'              => 'many2one',
                'foreign_object'    => 'core\User',
                'default'           => EQ_ROOT_USER_ID
            ],
            'modified' => [
                'type'              => 'datetime',
                'default'           => fn() => time(),
                'readonly'          => true
            ],
            // date and token of the exclusive object lock, when any
            'locked' => [
                'type'              => 'datetime',
                'readonly'          => true
            ],
            'lock' => [
                'type'              => 'string',
                'usage'             => 'text/plain:16',
                'readonly'          => true
            ],
            // #memo - when set to true, modifier points to the user who deleted the object and modified is the time of the deletion
            'deleted' => [
                'type'              => 'boolean',
                'default'           => false
            ],
            // system related state of the object
            'state' => [
                'type'              => 'string',
                'usage'             => 'text/plain:25',
                'selection'         => ['draft', 'instance', 'archive'],
                'default'           => 'instance'
            ]
        ];
        return $special_columns;
    }

    /**
     * Gets the Model full name (class including namespace).
     * Return the name of the current class (same as declaration) with its full namespace.
     *
     * @return string
     */
    public static function getType() {
        return static::class;
    }

    /**
     * Returns the canonical model class stored in the `model` field.
     * This is the source of truth for persistent model identity, including for virtual classes,
     * and, unlike `getModelScope()`, it never returns null.
     */
    public static function getModelClass(): string {
        return static::class;
    }

    /**
     * Converts a model class name to its conventional SQL identifier.
     */
    final public static function getSlug(?string $class=null): string {
        return strtolower(str_replace('\\', '_', $class ?? static::class));
    }

    /**
     * Returns the model discriminator used to scope ORM operations.
     *
     * The discriminator corresponds to the value stored in the `model` field and is used to distinguish concrete models sharing the same table.
     * A model defining a new storage table has no discriminator scope and therefore operates on the full underlying table.
     * Child entities sharing that table are scoped to records whose `model` value matches their discriminator.
     * Child classes may override this method to reuse another model discriminator or to disable model filtering by returning null.
     *
     * @return string|null Fully qualified model class used as discriminator, or null when no model restriction applies.
     */
    public static function getModelScope(): ?string {
        $parent = get_parent_class(static::class);

        // first entity of hierarchy: full table
        if(!$parent || $parent === __CLASS__) {
            return null;
        }

        // first entity using a distinct storage table: full table
        if(static::getModelTable() !== $parent::getModelTable()) {
            return null;
        }

        // sub-type: only own records
        return static::class;
    }

    /**
     * Gets the Model readable name (meant for UI).
     * This method is meant to be overridden by children classes to define their own name.
     *
     * @access public
     * @return string
     */
    public static function getName() {
        return 'Model';
    }

    /**
     * Gets the URL associated with the class (expected to related to UI route displaying a form for a single object).
     *
     * @return string
     */
    public static function getLink() {
        return '';
    }

    /**
     * Gets the Model description.
     * This method is meant to be overridden by children classes.
     *
     * @access public
     * @return string
     */
    public static function getDescription() {
        return 'Interface for model definition classes.';
    }

    /**
     * Gets the object schema.
     *
     * @access public
     * @return array
     */
    public final function getSchema() {
        return $this->schema;
    }

    /**
     * Returns fields as Field objects.
     *
     * @return Field[]    Associative array mapping fields names with their related Field instances.
     */
    public final function getFields() {
        return $this->fields;
    }

    /**
     * Returns a Field object that corresponds to the descriptor of the given field (from schema).
     * If a field is an alias, it is the final descriptor of the alias chain that is returned.
     *
     * @return Field        Field object holding the descriptor of the given field.
     */
    public final function getField($field): ?Field {
        if(isset($this->schema[$field])) {
            $type = $this->schema[$field]['type'];
            while($type == 'alias') {
                $field = $this->schema[$field]['alias'];
                $type = $this->schema[$field]['type'];
            }
        }
        return $this->fields[$field] ?? null;
    }

    /**
     * Provide the final field targeted by a field (handle aliases)
     * This method should be used for type comparisons and when checking field structure validity.
     *
     * @deprecated
     */
    public final function field($field) {
        $type = $this->schema[$field]['type'];
        while($type == 'alias') {
            $field = $this->schema[$field]['alias'];
            $type = $this->schema[$field]['type'];
        }
        return $this->schema[$field];
    }

    /**
     * Returns values of static instance (default values).
     *
     */
    public final function getValues() {
        return $this->values;
    }

    /**
     * Returns the user-defined part of the schema (i.e. fields list with types and other attributes).
     * This method must be overridden by children classes.
     *
     */
    public static function getColumns() {
        return [];
    }

    /**
     * Returns the workflow associated with the entity.
     * This method is meant to be overridden by children classes.
     *
     */
    public static function getWorkflow() {
        return [];
    }


    /**
     * Returns an associative array describing the roles that are defined on the current entity.
     *
     * Roles descriptor example:
     *   return [
     *       'owner': {
     *            'description': ""
     *        },
     *        'admin': {
     *            'description': "",
     *            'implied_by': ['owner']
     *        },
     *        'editor': {
     *            'description': "",
     *            'implied_by': ['admin']
     *        },
     *        'viewer': {
     *            'description': "",
     *            'implied_by': ['editor']
     *        }
     *    ]
     */
    public static function getRoles() {
        return [];
    }

    /**
     * Returns the associative array mapping names of available policies for current entity with related descriptors.
     * This method is meant to be overridden by children classes.
     *
     * A policy descriptor contains a description and a pointer to the policy handler (method).
     * Policy handlers are meant to receive a collection and a user_id, and return an associative array mapping errors ids with their related description.
     * If returned array is empty, the context complies with the policy.
     *
     * Policy descriptor example :
     *
     *  'publishable'   => [
	 *		'description'		=> "Policy defining the rules for an object to be publishable.",
	 *		'function'          => 'policyPublishable'
	 *	]
     *
     */
    public static function getPolicies() {
        return [];
    }

    /**
     * Returns the associative array mapping actions names with related descriptors of the actions defined by the entity.
     * This method is meant to be overridden by children classes.
     *
     */
    public static function getActions() {
        return [];
    }

    /**
     * Returns the associative array mapping generic Collection operations with the policy rules that must be complied with.
     * This method is meant to be overridden by children classes.
     *
     * Operation policies are used to condition generic CRUD operations according to contextual or transversal rules.
     * They do not define the structural CRUD surface of the entity: this is the responsibility of getCapabilities().
     * Global capability rules do not grant permissions to users or groups: this remains the responsibility of ACLs, roles and
     * AccessController. Contextual capability rules may define explicit structural exceptions that are allowed before ACLs.
     *
     * Operation policies are evaluated after capabilities and ACLs. Generic Collection CRUD operations use them
     * for CREATE, READ, UPDATE, and DELETE; cloning additionally uses READ on the source and CREATE plus UPDATE
     * on the target class.
     * Deprecated `can...()` guards may still run afterwards for backward compatibility.
     *
     * Each operation must be indexed by EQ_R_CREATE, EQ_R_READ, EQ_R_UPDATE, or EQ_R_DELETE.
     * Each operation maps to a set of scopes.
     *
     * The "*" scope defines the default rule for the whole operation.
     *
     * For READ and UPDATE operations, field names may be used as scopes.
     * Field-scoped rules apply only when the related field is involved in the operation.
     *
     * A scope rule can be:
     *
     * - true: the scope is allowed without additional policy at this level;
     * - false: the scope is denied;
     * - an array of policy names declared by getPolicies(): the scope is allowed only if all listed policies are satisfied.
     *
     * Field-scoped rules do not expose fields by themselves.
     * They only restrict fields that are already exposed by capabilities, ACLs and field descriptors.
     *
     * If a field has no explicit rule, it inherits the "*" rule.
     * If "*" is false, fields are denied by default unless they define their own explicit rule.
     * Cloning evaluates EQ_R_READ on the source objects, then EQ_R_CREATE and EQ_R_UPDATE on the target class.
     *
     * Operation policy map example:
     *
     *  EQ_R_UPDATE => [
     *      '*' => [
     *          'same_organization'
     *      ],
     *
     *      'name' => true,
     *
     *      'description' => [
     *          'editable_state'
     *      ],
     *
     *      'amount' => [
     *          'accounting_period_open',
     *          'not_posted'
     *      ],
     *
     *      'internal_reference' => false
     *  ],
     *
     *  EQ_R_DELETE => [
     *      '*' => [
     *          'same_organization',
     *          'deletable_state'
     *      ]
     *  ]
     *
     */
    public static function getOperationPolicies() {
        return [];
    }

    /**
     * Returns a map of constraint items associating fields with validation functions.
     * This method is meant to be overridden by children classes.
     *
     * Items should have following structure :
     *        'field_name' =>  [
     *            'error_id' => [
     *                'message'       => 'error message',
     *                 'function'     => function ($field_new_value, $other_new_values) {
     *                     return (bool) $result;
     *                 }
     *             ]
     *            ]
     *
     */
    public static function getConstraints() {
        return [];
    }

    /**
     * Returns an associative array mapping field names with their default values.
     * If overloaded, methods from children classes must merge their result with values returned from parent class.
     *
     */
    public function getDefaults() {
        $defaults = [];
        foreach($this->schema as $field => $definition) {
            if(isset($definition['default'])) {
                $defaults[$field] = $definition['default'];
            }
        }
        return $defaults;
    }

    public function getSettingDefaults() {
        $setting_defaults = [];
        foreach($this->schema as $field => $definition) {
            if(isset($definition['setting_default'])) {
                $setting_defaults[$field] = $definition['setting_default'];
            }
        }
        return $setting_defaults;
    }

    /**
     * Explicit unique keys declared by the model.
     * This method can be overridden to define a more precise set of unique constraints (i.e when keys are formed of several fields).
     *
     * @return string[][]
     */
    public static function getUniqueKeys(): array {
        return [];
    }

    /**
     * Effective unique keys, including field attributes.
     *
     * @return string[][]
     */
    final public static function getResultingUniqueKeys(): array {
        static $cache = [];

        $model_class = static::class;

        if(isset($cache[$model_class])) {
            return $cache[$model_class];
        }

        $unique_keys = static::getUniqueKeys();

        // Reproduce the parent -> child column aggregation performed by buildSchema().
        $classes = [static::class];
        $parent_class = get_parent_class(static::class);

        while($parent_class !== false && $parent_class !== self::class) {
            array_unshift($classes, $parent_class);
            $parent_class = get_parent_class($parent_class);
        }

        $columns = self::getSpecialColumns();

        foreach($classes as $class) {
            $columns = array_replace(
                $columns,
                (array) $class::getColumns()
            );
        }

        // Scan after the complete merge so child field overrides are respected.
        foreach($columns as $field => $definition) {
            if(!empty($definition['unique'])) {
                $unique_keys[] = [$field];
            }
        }

        // Deduplicate without altering the order of fields inside a key.
        $result = [];

        foreach($unique_keys as $unique_key) {
            $unique_key = array_values($unique_key);
            $result[json_encode($unique_key)] = $unique_key;
        }

        $cache[$model_class] = array_values($result);

        return $cache[$model_class];
    }

    /**
     * @deprecated Use getUniqueKeys() instead.
     */
    public function getUniques(): array {
        return static::getUniqueKeys();
    }

    /**
     * @deprecated Use getUniqueKeys() instead.
     */
    public function getUnique() {
        return static::getUniqueKeys();
    }

    /**
     * Provide a list of additional composite indexes.
     *
     * Each entry must be an array of field names defining the index.
     *
     * Example:
     * [
     *     ['condo_id'],
     *     ['condo_id', 'status'],
     *     ['status', 'date']
     * ]
     *
     * This method is meant to be overridden in child classes.
     */
    public function getIndexes(): array {
        return [];
    }

    /**
     * Checks whether the entity has a given flag.
     */
    public static function hasFlag(int $flag): bool {
        return ((static::getFlags() & $flag) === $flag);
    }

    /**
     * Checks whether the entity is abstract according to its PHP declaration.
     */
    final public static function isAbstract(): bool {
        return (new \ReflectionClass(static::class))->isAbstract();
    }

    public static function getFlags(): int {
        return 0;
    }

    /**
     * Returns the structural operation capabilities exposed by the entity.
     *
     * @deprecated Do not introduce new overrides. Declare new CREATE, READ, UPDATE, and DELETE rules through
     *             getOperationPolicies() and named policies through getPolicies(). Existing overrides must remain
     *             until every capability caller, including draft and instantiate flows, supports operation policies.
     */
    public static function getCapabilities(): array {
        $capabilities = [
            EQ_R_CREATE => true,
            EQ_R_READ   => true,
            EQ_R_UPDATE => true,
            EQ_R_DELETE => true,
            EQ_R_MANAGE => true
        ];

        // default capability for system entities : read-only + creation through ORM only
        if(static::hasFlag(EQ_FLAG_SYSTEM)) {
            $capabilities[EQ_R_CREATE] = false;
            $capabilities[EQ_R_READ]   = true;
            $capabilities[EQ_R_UPDATE] = false;
            $capabilities[EQ_R_DELETE] = false;
            $capabilities[EQ_R_MANAGE] = false;
        }

        return $capabilities;
    }


    /**
     * Returns the DB table used for storing objects of the current class.
     *
     * By default, models share the table of the first class inheriting directly
     * from Model. An abstract parent defines a new storage boundary: its first
     * concrete descendant uses its own table. A child class may also override
     * this method to define an explicit storage boundary.
     *
     * @return string
     */
    public static function getModelTable() /*: string*/ {

        $entity = static::class;

        while(true) {

            $parent = get_parent_class($entity);

            // first entity directly inheriting from root Model
            if(!$parent || $parent === __CLASS__) {
                break;
            }

            // first concrete entity below an abstract parent
            if($parent::isAbstract()) {
                break;
            }

            $entity = $parent;
        }

        return static::getSlug($entity);
    }

    /**
     * Returns the DB table used for storing objects of the current class.
     *
     * @deprecated Use static::getModelTable() instead.
     *
     * @return string
     */
    public function getTable() {
        return static::getModelTable();
    }

    /**
     * Handler for virtual static methods: use classname to invoke a Collection method, if available.
     *
     * @param  string   $name       Name of the called method.
     * @param  array    $arguments  Array holding a list of arguments to relay to the invoked method.
     */
    public static function __callStatic($name, $arguments) {
        if(is_callable('equal\orm\Collections::getInstance')) {
            $factory = Collections::getInstance();
            $collection = $factory->create(get_called_class());
            // check that the method actually exists
            if(is_callable([$collection, $name])) {
                return call_user_func_array([$collection, $name], $arguments);
            }
            else {
                trigger_error("ORM::call to non-existing (or non-accessible) method `$name` on Collection class", EQ_REPORT_ERROR);
                throw new \Exception("unknown_method", EQ_ERROR_INVALID_PARAM);
            }
        }
        return null;
    }

    /*
    #todo
    Complete "Collection" logic, by allowing same methods on single objects.
    When called, these create a Collection with a single object and call the target method and return the result

        clone()     ->  new object (Model)
        update()    ->  original (modified) object ($this)
        delete()    ->  (void)

    example:

        public function delete() {
            ($this->getType())::id($this->fields['id'])->delete();
        }

    */

}
