<?php
/*
    This file is part of the eQual framework <https://github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\data\adapt\adapters\txt;

use equal\data\adapt\DataAdapter;
use equal\data\DataFormatter;
use equal\orm\UsageFactory;
use equal\orm\usages\Usage;
use equal\orm\usages\UsageScor;
use equal\html\HTMLToText;

class DataAdapterTxtText implements DataAdapter {

    public function getType() {
        return 'txt/text';
    }

    public function castInType(): string {
        return 'string';
    }

    public function castOutType($usage=null): string {
        return '';
    }

    /**
     * Handles the conversion to the PHP type equivalent.
     * Adapts the input value from TXT type to PHP type (TXT -> PHP).
     *
     * @param mixed         $value      Value to be adapted.
     * @param string|Usage  $usage      The usage descriptor the adaptation is requested for.
     * @param string        $locale     The locale to be used for adaptation.
     * @return mixed
     */
	public function adaptIn($value, $usage, $locale='en') {
        if(is_null($value)) {
            return null;
        }
        if(!($usage instanceof Usage)) {
            $usage = UsageFactory::create($usage);
        }
        return $usage->normalize((string) $value);
    }

    /**
     * Handles the conversion to the type targeted by the DataAdapter.
     * Adapts the input value from PHP type to TXT type (PHP -> TXT).
     *
     * @param mixed         $value      Value to be adapted.
     * @param string|Usage  $usage      The usage descriptor the adaptation is requested for.
     * @param string        $locale     The locale to be used for adaptation.
     * @return mixed
     */
    public function adaptOut($value, $usage, $locale='en') {
        $result = null;
        if(!is_null($value)) {
            if(!($usage instanceof Usage)) {
                $usage = UsageFactory::create((string) $usage);
            }
            if(in_array($usage->getType(), ['password', 'secret'], true)) {
                return '[redacted]';
            }
            if($usage->getType() === 'phone') {
                return DataFormatter::format((string) $value, 'phone');
            }
            if($usage instanceof UsageScor) {
                return DataFormatter::format((string) $value, 'scor/'.$usage->getSubtype());
            }
            $subtype = $usage->getSubtype();
            switch($subtype) {
                case 'html':
                    $result = HTMLToText::convert($value, false);
                case 'markdown':
                    // #todo - convert from MD
                case 'wiki':
                    // #todo - convert from wikitext
                default:
                    $result = (string) $value;
            }
        }
        return $result;
    }

}
