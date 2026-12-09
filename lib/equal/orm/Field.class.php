<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\orm;

use equal\orm\UsageFactory;
use equal\orm\usages\Usage;

class Field {

    public const MAP_TYPE_USAGE = [
        'boolean'       => 'number/boolean',
        'integer'       => 'number/integer:' . (PHP_INT_SIZE === 8 ? 18 : 9),
        'float'         => 'number/real:10.2',
        'string'        => 'text/plain:255',
        'text'          => 'text/plain:32000',
        'date'          => 'date/plain',
        'datetime'      => 'date/time',
        'time'          => 'time/plain',
        'binary'        => 'binary/plain:16000000',
        'file'          => 'binary/plain:16000000',
        'many2one'      => 'number/integer:9',
        'one2many'      => 'array',
        'many2many'     => 'array',
        'array'         => 'array'
    ];

    /**
     * Descriptor of the field.
     * In addition to properties from `Model::getColumns()`, `Field::descriptor` always as a `result_type` property.
     *
     * @var array
     */
    private $descriptor = [];

    /** @var Usage|null */
    private $usage = null;

    /**
     * Field name, if provided.
     * @var string
     */
    private $name = '';

    /**
     * ORM type of the Field instance.
     * @var string|null
     */
    private $type = null;

    /**
     * @param array $descriptor Associative array mapping field properties and their values.
     * @phpstan-ignore constructor.unusedParameter (kept for service-container compatibility)
     */
    public function __construct(array $descriptor, string $field_name='', string $class_name='', string $package_name='') {
        if(isset($descriptor['type'])) {
            $this->type = $descriptor['type'];
        }
        $this->descriptor = $descriptor;
        $this->name = $field_name;
        // ensure local descriptor always has a result_type property
        if(!isset($descriptor['result_type'])) {
            // computed fields MUST declare an explicit result_type
            if($this->type === 'computed') {
                trigger_error("ORM::missing result_type for computed field `{$this->name}`", E_USER_WARNING);
            }
            $this->descriptor['result_type'] = $this->type;
        }
        if(strlen($package_name) > 0 && in_array($this->descriptor['result_type'], ['one2many', 'many2one', 'many2many'])) {
            if(isset($this->descriptor['foreign_object']) && strpos($this->descriptor['foreign_object'], '\\') !== false) {
                $foreignEntity = new Entity($this->descriptor['foreign_object']);
                if($foreignEntity->getPackageName() != $package_name) {
                    $this->descriptor['foreign_object'] = $package_name.'\\'.$this->descriptor['foreign_object'];
                }
            }
        }
    }

    public function getDescriptor(): array {
        return $this->descriptor;
    }

    public function __toString() {
        return $this->name;
    }

    /**
     * Provides the usage string equivalent of the type of the Field instance.
     * This method maps `types` (implicit usage format) with explicit usage formats.
     *
     * #todo - we should know in advance if usage attribute resolves to an usage known of UsageFactory
     * (otherwise, we should fallback to result_type)
     *
     */
    protected function getUsageString(): string {
        $result = $this->descriptor['usage'] ?? '';
        if(!strlen($result)) {
            $type = $this->descriptor['result_type'];
            $result = self::MAP_TYPE_USAGE[$type] ?? $type;
        }
        return $result;
    }

    /**
     * Provides the pseudo Content-Type associated with the ORM type of the field.
     * Such Content-Types should be recognized by any DataAdapter.
     */
    public function getContentType(): string {
        static $map = [
            'boolean'       => 'number/boolean',
            'integer'       => 'number/integer',
            'float'         => 'number/real',
            'string'        => 'text/plain',
            'date'          => 'date/plain',
            'datetime'      => 'date/datetime',
            'time'          => 'time/plain',
            'binary'        => 'binary/plain',
            'file'          => 'binary/plain',
            'many2one'      => 'number/natural',
            'one2many'      => 'array',
            'many2many'     => 'array',
            'array'         => 'array'
        ];
        $type = $this->descriptor['result_type'];
        return $map[$type] ?? $type;
    }

    public function getUsage(): Usage {
        if(is_null($this->usage)) {
            // by default, use the usage string for which the field type is an alias
            $this->usage = UsageFactory::create($this->getUsageString());
            trigger_error("ORM::no usage set for field `{$this->name}`: assigned to `" . $this->getUsageString() . "`", EQ_REPORT_DEBUG);
        }
        return $this->usage;
    }

    /**
     * Retrieves the constraints that apply on the field, according to its usage (explicit or implicit).
     *
     * @return array
     */
    public function getConstraints(): array {
        $constraints = $this->getUsage()->getConstraints();
        // add constraint based on 'selection', if present
        if(isset($this->descriptor['selection']) && count($this->descriptor['selection'])) {
            $selection = $this->descriptor['selection'];
            $constraints['invalid_choice'] = [
                    'message'   => "Value is not amongst selection choices.",
                    'function'  =>  function($value) use($selection) {
                        // allow reset to null (`selection` implies no restriction)
                        $found = is_null($value);
                        // handle both map and list
                        foreach($selection as $key => $val) {
                            // #memo - key can be both an index or an explicit choice value mapped with another value possibly of the same type
                            if($value === $key || $value === $val) {
                                $found = true;
                                break;
                            }
                        }
                        return $found;
                    }
                ];
        }

        // prevent null assignment for required fields
        if(isset($this->descriptor['required']) && $this->descriptor['required']) {
            $constraints['null_mandatory'] = [
                    'message'   => "Field is required and cannot be set to null.",
                    'function'  =>  function($value) {
                        return !is_null($value);
                    }
                ];
        }

        // add constraint based on 'pattern', if present
        if(isset($this->descriptor['pattern'])) {
            $pattern = (string) $this->descriptor['pattern'];
            $constraints['pattern_mismatch'] = [
                    'message'   => "Value does not match provided pattern.",
                    'function'  =>  function($value) use($pattern) {
                        return preg_match($pattern, $value);
                    }
                ];
        }

        // #todo - handle other possible descriptor attributes :'min', 'max', 'in', 'not in'
        // @see DataValidator

        return $constraints;
    }
}
