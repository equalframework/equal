<?php
/*
    This file is part of the eQual framework <http://www.github.com/cedricfrancoys/equal>
    Some Rights Reserved, Cedric Francoys, 2010-2021
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\orm\usages;


use equal\data\DataGenerator;

class UsageUri extends Usage {

    public function __construct(string $usage_str) {
        parent::__construct($usage_str);
        if($this->length == 0) {
            switch($this->getSubtype()) {
                case 'url':
                case 'url.relative':
                    $this->length = 1024;
                    break;
                case 'url.tel':
                    $this->length = 20;
                    break;
                case 'url.mailto':
                    // max according to RFC (64+@+255)
                    $this->length = 320;
                    break;
                case 'urn.iban':
                    $this->length = 34;
                    break;
                case 'urn.ean':
                    // EAN (EAN-13)
                    $this->length = 13;
                    break;
                default:
                    $this->length = 1024;
            }
        }
    }

    public function getConstraints(): array {
        switch($this->getSubtype()) {
            case 'url.relative':
                /*
                    /a
                    /a/b
                    /a/b/c
                    /support/#/ticket/833
                    /learning/#/course/0003/?mode=view&lang=en
                */
                return [
                    'invalid_url' => [
                        'message'   => 'String is not a valid relative URL.',
                        'function'  =>  function($value) {
                            return is_null($value) || (bool) (preg_match('/^\/([^\/])+(\/[a-zA-Z0-9\/%._=,-]*)?(\?[a-zA-Z0-9&=%._-]*)?(#[a-zA-Z0-9,%-\/]*)*(\?[a-zA-Z0-9&=%._-]*)?$/', $value));
                        }
                    ]
                ];
            case 'url':
                /*
                    https://www.goo-gle.com:80/path/sub/?test&a=b#fragment
                    //www.google.com.ua
                    https://mail.google.com
                    http://mail.google.com
                    ldap://localhost:389/ou=people,o=myOrganization
                    https://a.b.com:80/path/sub/?query=test&a=b#fragment
                    ftp://ftp.mozilla.org/pub/mozilla.org/firefox/releases/
                    dns://192.168.1.1/ftp.example.org?type=A
                    file://localhost/path
                    ircs://irc.example.com:6697/#channel1,#channel2
                    https://username:password@example.com:443
                    http://equal.run/support/#/ticket/833
                    http://equal.local/learning/#/course/0003/?mode=view&lang=en
                */
                return [
                    'invalid_url' => [
                        'message'   => 'String is not a valid URL.',
                        'function'  =>  function($value) {
                            return is_null($value) || (bool) (preg_match('/^((([a-zA-Z][a-zA-Z0-9+.-]*):)?\/\/)?(([a-zA-Z0-9.-]+)(:[a-zA-Z0-9.-]+)?@)?([a-zA-Z0-9.-]+|[0-9:.]+)(:[0-9]{1,5})?(\/[a-zA-Z0-9\/%._=,-]*)?(\?[a-zA-Z0-9&=%._-]*)?(#[a-zA-Z0-9,%-\/]*)*(\?[a-zA-Z0-9&=%._-]*)?$/', $value));
                        }
                    ]
                ];
            case 'url.tel':
                return [
                    'invalid_url' => [
                        'message'   => 'String is not a valid tel URL.',
                        'function'  =>  function($value) {
                            return is_null($value) || (bool) (preg_match('/^tel:((\+[1-9]{2,3})|00)?[0-9]+$/', $value));
                        }
                    ]
                ];
            case 'url.mailto':
                return [
                    'invalid_url' => [
                        'message'   => 'String is not a valid mailto URL.',
                        'function'  =>  function($value) {
                            return is_null($value) || (bool) (preg_match('/^mailto:([_a-z0-9-]+)(\.[_a-z0-9+-]+)*@([a-z0-9-]+)(\.[a-z0-9-]+)*(\.[a-z]{2,13})$/', $value));
                        }
                    ]
                ];
            case 'urn.iban':
                return [
                    'invalid_iban_syntax' => [
                        'message'   => 'Bank account must be a valid IBAN number.',
                        'function'  =>  function($value) {
                            return is_null($value) || (bool) (preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $value));
                        }
                    ],
                   'invalid_iban_modulo' => [
                        'message'   => 'Bank account must be a valid IBAN number.',
                        'function'  =>  function($value) {
                            $iban = substr($value, 4).substr($value, 0, 4);
                            $number = preg_replace_callback(
                                '/[A-Z]/',
                                static fn(array $matches): string => (string) (ord($matches[0]) - 55),
                                $iban
                            );

                            $mod = 0;
                            foreach(str_split($number) as $digit) {
                                $mod = ($mod * 10 + (int) $digit) % 97;
                            }

                            return $mod === 1;
                        }
                    ]
                ];
            case 'urn.ean':
                return [
                    'invalid_ean' => [
                        'message'   => 'String is not a valid EAN-13.',
                        'function'  =>  function($value) {
                            return is_null($value) || (bool) (preg_match('/^[0-9]{13}$/', $value));
                        }
                    ]
                ];
        }
        return [];
    }

    public function generateRandomValue(): string {
        switch($this->getSubtype()) {
            case 'url.relative':
                return DataGenerator::relativeUrl();
            case 'url.tel':
                return DataGenerator::urlTel();
            case 'url.mailto':
                return DataGenerator::urlMailto();
            case 'urn.iban':
                return DataGenerator::iban();
            case 'urn.ean':
                return DataGenerator::ean13();
            case 'url':
            default:
                return DataGenerator::url();
        }
    }

}
