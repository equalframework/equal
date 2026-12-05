<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\setting;

use equal\organic\Service;

class SettingManager extends Service {

    public static function constants() {
        return ['DEFAULT_LANG'];
    }

    public static function getServiceDependencies(): array {
        return [
            'orm'
        ];
    }

    public static function getModelDependencies(): array {
        return [
            'setting'          => \core\setting\Setting::class,
            'setting_choice'   => \core\setting\SettingChoice::class,
            'setting_section'  => \core\setting\SettingSection::class,
            'setting_sequence' => \core\setting\SettingSequence::class,
            'setting_value'    => \core\setting\SettingValue::class
        ];
    }

    /**
     * @return class-string<\equal\orm\Model>
     */
    protected function getModel(string $name): string {
        return $this->getModelDependency($name);
    }

    protected function getSelectorKeys(): array {
        return ['user_id'];
    }

    public function getSecuritySelectors($user_id): array {
        return [
            ['user_id' => $user_id],
            []
        ];
    }

    private function buildCacheIndex(string $package, string $section, string $code, array $selector=[], ?string $lang=null): string {
        $parts = [$package, $section, $code];

        foreach($this->getSelectorKeys() as $key) {
            $parts[] = $selector[$key] ?? '';
        }

        $parts[] = $lang ?? constant('DEFAULT_LANG');

        return implode('.', $parts);
    }

    private function getCache(string $package, string $section, string $code, array $selector=[], ?string $lang=null) {
        $index = $this->buildCacheIndex($package, $section, $code, $selector, $lang);
        return $GLOBALS['_equal_core_setting_cache'][$index] ?? null;
    }

    private function setCache(string $package, string $section, string $code, $value, array $selector=[], ?string $lang=null): void {
        $index = $this->buildCacheIndex($package, $section, $code, $selector, $lang);

        if(!isset($GLOBALS['_equal_core_setting_cache'])) {
            $GLOBALS['_equal_core_setting_cache'] = [];
        }

        $GLOBALS['_equal_core_setting_cache'][$index] = $value;
    }

    private function getSettingId(string $package, string $section, string $code) {
        $orm = $this->inject('orm');
        $index = $package . '.' . $section . '.' . $code;

        if(!isset($GLOBALS['_equal_core_setting_cache'][$index])) {
            $settings_ids = $orm->search($this->getModel('setting'), [
                ['package', '=', $package],
                ['section', '=', $section],
                ['code', '=', $code]
            ]);

            if(!is_array($settings_ids) || !count($settings_ids)) {
                return null;
            }

            if(!isset($GLOBALS['_equal_core_setting_cache'])) {
                $GLOBALS['_equal_core_setting_cache'] = [];
            }

            $GLOBALS['_equal_core_setting_cache'][$index] = current($settings_ids);
        }

        return $GLOBALS['_equal_core_setting_cache'][$index];
    }

    private function settingExists(string $package, string $section, string $code): bool {
        return $this->getSettingId($package, $section, $code) !== null;
    }

    private function getSettingValueId(int $setting_id, array $selector) {
        $orm = $this->inject('orm');
        $domain = [['setting_id', '=', $setting_id]];

        foreach($selector as $field => $value) {
            $domain[] = [$field, '=', $value];
        }

        foreach($this->getSelectorKeys() as $field) {
            if(!array_key_exists($field, $selector)) {
                $domain[] = [$field, 'is', null];
            }
        }

        $setting_values_ids = $orm->search($this->getModel('setting_value'), $domain);

        if(!is_array($setting_values_ids) || !count($setting_values_ids)) {
            return null;
        }

        if(count($setting_values_ids) > 1) {
            trigger_error("APP::ambiguity detected for values of setting {$setting_id} with given selector " . serialize($selector), EQ_REPORT_INFO);
        }

        return current($setting_values_ids);
    }

    private function getSettingSequenceId(int $setting_id, array $selector) {
        $orm = $this->inject('orm');
        $domain = [['setting_id', '=', $setting_id]];

        foreach($selector as $field => $value) {
            $domain[] = [$field, '=', $value];
        }

        foreach($this->getSelectorKeys() as $field) {
            if(!array_key_exists($field, $selector)) {
                $domain[] = [$field, 'is', null];
            }
        }

        $setting_sequences_ids = $orm->search($this->getModel('setting_sequence'), $domain);

        if(!is_array($setting_sequences_ids) || !count($setting_sequences_ids)) {
            return null;
        }

        return count($setting_sequences_ids) === 1 ? current($setting_sequences_ids) : null;
    }

    private function createSetting(string $package, string $section, string $code, string $type='string'): int {
        $orm = $this->inject('orm');
        $setting_id = $this->getSettingId($package, $section, $code);

        if($setting_id) {
            return $setting_id;
        }

        $section_model = $this->getModel('setting_section');
        $sections_ids = $orm->search($section_model, ['code', '=', $section]);

        if(!is_array($sections_ids) || !count($sections_ids)) {
            trigger_error("APP::creating non-existing setting section {$section}.", EQ_REPORT_INFO);
            $sections_ids = (array) $orm->create($section_model, ['name' => $section, 'code' => $section]);
        }

        $setting_id = $orm->create($this->getModel('setting'), [
            'package'       => $package,
            'section'       => $section,
            'section_id'    => current($sections_ids),
            'code'          => $code,
            'type'          => $type
        ]);

        $index = $package . '.' . $section . '.' . $code;
        $GLOBALS['_equal_core_setting_cache'][$index] = $setting_id;

        return $setting_id;
    }

    private function createValue(int $setting_id, array $selector=[], $default=null): int {
        $orm = $this->inject('orm');
        $setting_value_id = $this->getSettingValueId($setting_id, $selector);

        if($setting_value_id) {
            return $setting_value_id;
        }

        $values = [
            'setting_id' => $setting_id,
            'value'      => $default
        ];

        foreach($selector as $field => $value) {
            $values[$field] = $value;
        }

        foreach($this->getSelectorKeys() as $field) {
            if(!array_key_exists($field, $selector)) {
                $values[$field] = null;
            }
        }

        return $orm->create($this->getModel('setting_value'), $values);
    }

    private function createSequence(int $setting_id, array $selector=[], $default=1): int {
        $orm = $this->inject('orm');
        $setting_sequence_id = $this->getSettingSequenceId($setting_id, $selector);

        if($setting_sequence_id) {
            return $setting_sequence_id;
        }

        $values = [
            'setting_id' => $setting_id,
            'value'      => $default
        ];

        foreach($selector as $field => $value) {
            $values[$field] = $value;
        }

        foreach($this->getSelectorKeys() as $field) {
            if(!array_key_exists($field, $selector)) {
                $values[$field] = null;
            }
        }

        return $orm->create($this->getModel('setting_sequence'), $values);
    }

    public function setSequence(string $package, string $section, string $code, int $value, array $selector=[]) {
        $orm = $this->inject('orm');
        if(!$this->settingExists($package, $section, $code)) {
            return false;
        }

        $setting_id = $this->getSettingId($package, $section, $code);
        if(!$setting_id) {
            return false;
        }

        $setting_sequence_id = $this->getSettingSequenceId($setting_id, $selector);
        if(!$setting_sequence_id) {
            $setting_sequence_id = $this->createSequence($setting_id, $selector);
            if($setting_sequence_id <= 0) {
                return false;
            }
        }

        $orm->update($this->getModel('setting_sequence'), (array) $setting_sequence_id, ['value' => $value]);

        return $value;
    }

    public function ensureValue(string $package, string $section, string $code, $default=null, array $selector=[], string $lang=null): void {
        if(!$this->settingExists($package, $section, $code)) {
            $type = str_replace('double', 'float', gettype($default));
            $setting_id = $this->createSetting(
                $package,
                $section,
                $code,
                in_array($type, ['boolean', 'integer', 'float', 'string'], true) ? $type : 'string'
            );
        }
        else {
            $setting_id = $this->getSettingId($package, $section, $code);
        }

        if(!$this->getSettingValueId($setting_id, $selector)) {
            $this->createValue($setting_id, $selector, $default);
        }
    }

    /** @deprecated Use ensureValue() instead. */
    public function assertValue(string $package, string $section, string $code, $default=null, array $selector=[], string $lang=null): void {
        $this->ensureValue($package, $section, $code, $default, $selector, $lang);
    }

    public function ensureSequence(string $package, string $section, string $code, $default=1, array $selector=[], string $lang=null): void {
        $orm = $this->inject('orm');
        if(!$this->settingExists($package, $section, $code)) {
            $setting_id = $this->createSetting($package, $section, $code);
            $orm->update($this->getModel('setting'), (array) $setting_id, ['is_sequence' => true]);
        }
        else {
            $setting_id = $this->getSettingId($package, $section, $code);
        }

        if(!$this->getSettingSequenceId($setting_id, $selector)) {
            $this->createSequence($setting_id, $selector, $default);
        }
    }

    /** @deprecated Use ensureSequence() instead. */
    public function assertSequence(string $package, string $section, string $code, $default=1, array $selector=[], string $lang=null): void {
        $this->ensureSequence($package, $section, $code, $default, $selector, $lang);
    }

    public function getValue(string $package, string $section, string $code, $default=null, array $selectors=[], string $lang=null) {
        $orm = $this->inject('orm');
        $setting_id = $this->getSettingId($package, $section, $code);
        if(!$setting_id) {
            return $default;
        }

        if(empty($selectors) || !array_is_list($selectors)) {
            $selectors = [$selectors];
        }

        $lang = $lang ?? constant('DEFAULT_LANG');
        $setting_value = null;

        foreach($selectors as $selector) {
            $cached_value = $this->getCache($package, $section, $code, $selector, $lang);

            if($cached_value === null) {
                $setting_value_id = $this->getSettingValueId($setting_id, $selector);
                if(!$setting_value_id) {
                    continue;
                }

                $settings = $orm->read($this->getModel('setting'), (array) $setting_id, ['type', 'is_multilang']);
                $setting = array_pop($settings);
                $values_lang = $setting['is_multilang'] ? $lang : constant('DEFAULT_LANG');
                $setting_values = $orm->read($this->getModel('setting_value'), (array) $setting_value_id, ['value'], $values_lang);

                if($setting_values > 0 && count($setting_values)) {
                    $value = $setting_values[$setting_value_id]['value'];

                    if($value !== null) {
                        $result = $value;
                        $map_types = [
                            'boolean'  => 'boolean',
                            'integer'  => 'integer',
                            'float'    => 'double',
                            'string'   => 'string',
                            'many2one' => 'integer'
                        ];

                        settype($result, $map_types[$setting['type']] ?? 'string');
                        $this->setCache($package, $section, $code, $result, $selector, $lang);
                    }
                }
            }

            $setting_value = $this->getCache($package, $section, $code, $selector, $lang);
            if($setting_value !== null) {
                break;
            }
        }

        return $setting_value ?? $default;
    }

    public function getSequence(string $package, string $section, string $code, $default=null, array $selector=[]) {
        $orm = $this->inject('orm');
        $setting_id = $this->getSettingId($package, $section, $code);
        if(!$setting_id) {
            return $default;
        }

        $setting_sequence_id = $this->getSettingSequenceId($setting_id, $selector);
        if(!$setting_sequence_id) {
            return $default;
        }

        $sequences = $orm->read($this->getModel('setting_sequence'), (array) $setting_sequence_id, ['value']);

        return ($sequences > 0 && count($sequences)) ? $sequences[$setting_sequence_id]['value'] : $default;
    }

    public function setValue(string $package, string $section, string $code, $value, array $selector=[], string $lang=null) {
        $orm = $this->inject('orm');
        if(!$this->settingExists($package, $section, $code)) {
            return false;
        }

        $setting_id = $this->getSettingId($package, $section, $code);
        if(!$setting_id) {
            return false;
        }

        $setting_value_id = $this->getSettingValueId($setting_id, $selector);
        if(!$setting_value_id) {
            $setting_value_id = $this->createValue($setting_id, $selector);
            if($setting_value_id <= 0) {
                return false;
            }
        }

        $lang = $lang ?? constant('DEFAULT_LANG');
        $orm->update($this->getModel('setting_value'), (array) $setting_value_id, ['value' => $value], $lang);
        $this->setCache($package, $section, $code, $value, $selector, $lang);

        return $value;
    }

    public function fetchAndAdd(string $package, string $section, string $code, $increment=1, array $selector=[]) {
        $orm = $this->inject('orm');
        $setting_id = $this->getSettingId($package, $section, $code);
        if(!$setting_id) {
            return null;
        }

        $setting_sequence_id = $this->getSettingSequenceId($setting_id, $selector);
        if(!$setting_sequence_id) {
            return null;
        }

        $result = $orm->fetchAndAdd($this->getModel('setting_sequence'), $setting_sequence_id, 'value', $increment);

        if($result <= 0 || !count($result)) {
            return null;
        }

        return intval($result[$setting_sequence_id]);
    }

    public function formatNumber($number, $decimal_precision=null): string {
        $thousands_separator = $this->getValue('core', 'locale', 'numbers.thousands_separator', '.');
        $decimal_separator = $this->getValue('core', 'locale', 'numbers.decimal_separator', ',');

        if(is_null($decimal_precision)) {
            $decimal_precision = $this->getValue('core', 'locale', 'numbers.decimal_precision', 2);
        }

        $number = (float) $number;
        if(round($number, $decimal_precision) == 0.0) {
            $number = 0.0;
        }

        return number_format($number, $decimal_precision, $decimal_separator, $thousands_separator);
    }

    public function formatNumberCurrency($amount): string {
        $decimal_precision = $this->getValue('core', 'locale', 'currency.decimal_precision', 2);
        $symbol_position = $this->getValue('core', 'locale', 'currency.symbol_position', 'before');
        $currency = $this->getValue('core', 'locale', 'currency', '$');
        $is_negative = ((float) $amount < 0);
        $result = $this->formatNumber(abs((float) $amount), $decimal_precision);

        if($symbol_position == 'after') {
            $result .= ' ' . $currency;
        }
        elseif($symbol_position == 'before') {
            $result = $currency . ' ' . $result;
        }

        return $is_negative ? '-' . $result : $result;
    }

    public function parseFormat($format, $map): string {
        preg_match_all('/((%[0-9]{0,2}[ds])?({.*}))/mU', $format, $matches, PREG_OFFSET_CAPTURE, 0);

        $result_format = '';
        $last_offset = 0;
        $parts = [];
        $formats_map = [];

        if(count($matches[2])) {
            foreach($matches[2] as $match) {
                $formats_map[] = $match[0];
            }
        }

        if(count($matches[3])) {
            foreach($matches[3] as $index => $match) {
                $length = strlen($match[0]);
                $offset = $match[1];

                if($index == 0) {
                    $result_format .= substr($format, 0, $offset);
                    $last_offset = $offset;
                }

                $value_format = $formats_map[$index] ?? '';
                if(strlen($value_format) <= 0) {
                    $result_format .= '%s';
                }
                $result_format .= substr($format, $last_offset, $offset - $last_offset);
                $last_offset = $offset + $length;
                $parts[] = str_replace(['{', '}'], '', $match[0]);
            }
        }

        $result_format .= substr($format, $last_offset);
        $values = [];

        foreach($parts as $index => $part) {
            if(!isset($map[$part])) {
                $values[] = null;
                continue;
            }

            $value = $map[$part];
            $value_format = $formats_map[$index] ?? '';
            if(strlen($value_format) && substr($value_format, -1) == 'd') {
                if(is_numeric($value)) {
                    $modulo = pow(10, intval(str_replace(['%', 'd'], '', $value_format)));
                    $value = ((int) $value) % $modulo;
                }
                else {
                    $value_format = '%s';
                }
            }

            $values[] = $value;
        }

        return vsprintf($result_format, $values);
    }
}
