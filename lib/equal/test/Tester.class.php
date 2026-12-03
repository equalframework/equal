<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\test;

use equal\orm\Model;

class Tester {

    // array of failing tests
    private $failing;
    // array with tests results
    private $results;
    // array with tests to perform
    private $tests;

    public function __construct($tests=[]) {
        $this->failing = [];
        $this->tests = $tests;
        $this->results = [];
    }

    public function toArray() {
        $result = [
            'log'           => $this->results,
            'count_test'    => count($this->tests),
            'result'        => 'ok',
        ];
        // if something went wrong, append details
        if(count($this->failing)) {
            $result['result'] = 'ko';
            $result['failed'] = $this->failing;
        }
        return $result;
    }

    private static function array_equals($array1, $array2, $strict=false) {
        $res = true;
        if($strict && count($array1) != count($array2)) {
            return false;
        }
        foreach($array1 as $key => $value) {
            if(!isset($array2[$key]) || gettype($value) != gettype($array2[$key])) {
                $res = false;
            }
            else {
                if(gettype($value) == 'array') {
                    $res = self::array_equals($value, $array2[$key], $strict);
                }
                elseif($value != $array2[$key]) {
                    $res = false;
                }
            }
            if(!$res) {
                break;
            }
        }
        return $res;
    }

    public function test($test_id=0) {

        foreach($this->tests as $id => $test) {
            // #todo - throw new Exception("invalid test structure", QN_ERROR_INVALID_PARAM);
            // use a dedicated controller to check test unit structure validity

            // if a specific test ID was given, ignore other tests
            if($test_id && $id != $test_id) {
                continue;
            }

            $this->results[$id] = [
                'description'   => $test['description'],
                'logs'          => []
            ];

            $args = [];
            $result = null;
            $success = true;
            $precondition = null;

            if(isset($test['arrange']) && is_callable($test['arrange'])) {
                try {
                    $precondition = $test['arrange']();
                    $args = [$precondition];
                }
                catch(\Exception $e) {
                    $this->results[$id]['logs'][] = "Error while performing `arrange()`: ".$e->getMessage();
                    throw new \Exception("test {$id} raised an unexpected exception: ".$e->getMessage(), $e->getCode());
                }
            }

            if(isset($test['test']) && is_callable($test['test'])) {
                try {
                    $result = call_user_func_array($test['test'], $args);
                    if(in_array(gettype($result), (array) $test['return'])) {
                        if(isset($test['expected'])) {
                            if(gettype($result) == gettype($test['expected'])) {
                                if(gettype($result) == "array") {
                                    if(!self::array_equals($test['expected'], $result)) {
                                        $success = false;
                                    }
                                }
                                else {
                                    if($result != $test['expected']) {
                                        $success = false;
                                    }
                                }
                            }
                            else {
                                $success = false;
                            }
                        }
                    }
                    else {
                        $success = false;
                    }
                }
                catch(\Exception $e) {
                    $success = false;
                    $this->results[$id]['logs'][] = $e->getMessage();
                }
            }
            elseif(isset($test['act']) && is_callable($test['act'])) {
                try {
                    $result = call_user_func_array($test['act'], $args);
                    if(isset($test['assert']) && is_callable($test['assert'])) {
                        $success = call_user_func_array($test['assert'], [$result]);
                    }
                }
                catch(\Exception $e) {
                    $success = false;
                    $this->results[$id]['logs'][] = $e->getMessage();
                }
            }
            elseif(isset($test['assert']) && is_callable($test['assert'])) {
                try {
                    $success = call_user_func_array($test['assert'], $args);
                }
                catch(\Exception $e) {
                    $success = false;
                    $this->results[$id]['logs'][] = $e->getMessage();
                }
            }

            if(!$success) {
                $this->failing[] = $id;
            }

            if(isset($test['rollback']) && is_callable($test['rollback'])) {
                try {
                    call_user_func_array($test['rollback'], [$result]);
                }
                catch(\Exception $e) {
                    $this->results[$id]['logs'][] = "Error while performing `rollback()`: ".$e->getMessage();
                }
            }

            $this->results[$id]['status'] = $success ? 'ok' : 'ko';

            $result_txt = $result;
            if(gettype($result) == 'object') {
                $result_txt = get_class($result).' object';
                if(is_a($result, Model::getType())) {
                    $result_txt .= ':' . json_encode($result->toArray());
                }
            }
            elseif(gettype($result) == 'array') {
                $result_txt = json_encode($result);
            }
            else {
                $result_txt = (string) $result;
            }
            $this->results[$id]['result'] = (strlen($result_txt) > 255) ? substr($result_txt, 0, 255) . '[...]' : $result_txt;

            if(isset($test['expected'])) {
                $this->results[$id]['expected'] = $test['expected'];
            }

            if(isset($test['arrange'])) {
                $this->results[$id]['arrange'] = (gettype($precondition) == 'object') ? '('.get_class($precondition).' object)' : $precondition;
            }
        }

        return $this;
    }
}
