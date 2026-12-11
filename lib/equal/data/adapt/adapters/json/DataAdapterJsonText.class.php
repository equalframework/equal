<?php
/*
    This file is part of the eQual framework <https://github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\data\adapt\adapters\json;

use equal\data\adapt\DataAdapter;
use equal\orm\UsageFactory;
use equal\orm\usages\Usage;

class DataAdapterJsonText implements DataAdapter {

    public function getType() {
        return 'json/text';
    }

    public function castInType(): string {
        return 'string';
    }

    public function castOutType($usage=null): string {
        return 'String';
    }

    /**
     * Handles the conversion to the PHP type equivalent.
     * Adapts the input value from JSON type to PHP type (JSON -> PHP).
     *
     * @param mixed         $value      Value to be adapted.
     * @param string|Usage  $usage      The usage descriptor the adaptation is requested for.
     * @param string        $locale     The locale to be used for adaptation.
     * @return mixed
     */
	public function adaptIn($value, $usage, $locale='en') {
        $result = null;
        if(!is_null($value)) {
            $result = (string) $value;
            if(!($usage instanceof Usage)) {
                $usage = UsageFactory::create($usage);
            }
            switch($usage->getType()) {
                case 'phone':
                    $result = str_replace([' ', "\t", '(', ')', '.', '-', '/'], '', $result);
                    break;
                case 'email':
                    $result = trim($result);
                    break;
            }
        }
        return $result;
    }

    /**
     * Handles the conversion to the type targeted by the DataAdapter.
     * Adapts the input value from PHP type to JSON type (PHP -> JSON).
     *
     * @param mixed         $value      Value to be adapted.
     * @param string|Usage  $usage      The usage descriptor the adaptation is requested for.
     * @param string        $locale     The locale to be used for adaptation.
     * @return mixed
     */
    public function adaptOut($value, $usage, $locale='en') {
        if(is_null($value)) {
            return null;
        }
        if(!($usage instanceof Usage)) {
            $usage = UsageFactory::create((string) $usage);
        }
        if(in_array($usage->getType(), ['password', 'secret'], true)) {
            return '[redacted]';
        }
        return (string) $value;
    }

}
