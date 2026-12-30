<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\orm\usages;

/**
 * Structured payment references validated as compact strings, preserving leading zeros.
 *
 * - scor/iso follows ISO 11649. The prefix RF is followed by two modulo-97
 *   check digits and 1 to 21 ASCII letters or digits (5 to 25 characters total).
 *   Example RF47ABC123 is printed as RF47 ABC1 23.
 * - scor/bba is the Belgian structured communication. Its 10 data digits
 *   are followed by a two-digit modulo-97 remainder (97 when the remainder is zero).
 *   Example 001234567803 is printed as +++001/2345/67803+++.
 * - scor/cur is the Dutch payment reference. It has 7, 9 to 14, or 16 digits.
 *   The 7-digit format has no check digit. The other formats start with a
 *   weighted modulo-11 check digit. In the 9- to 14-digit formats, the second
 *   digit encodes the number of remaining digits modulo 10.
 *   Example 271234567 is printed as 2 7123 4567.
 *
 * Normalization removes spaces (including non-breaking spaces), tabs and
 * line breaks, uppercases ISO references, and strips slashes and enclosing
 * plus signs from printed BBA references.
 * A descriptor such as scor/iso:5 sets a maximum compact length of 5 characters.
 */
class UsageScor extends Usage {

    private const LENGTHS = [
        'iso'   => 25,
        'bba'   => 12,
        'cur'   => 16
    ];

    public function __construct(string $usage_str) {
        parent::__construct($usage_str);
        if($this->length === 0) {
            $this->length = self::LENGTHS[$this->getSubtype()] ?? 0;
        }
    }

    public function normalize(mixed $value): mixed {
        if(!is_string($value)) {
            return $value;
        }

        $compact = str_replace([' ', "\t", "\r", "\n", "\u{00A0}", "\u{202F}"], '', $value);
        return match($this->getSubtype()) {
            'iso' => strtoupper($compact),
            'bba' => preg_replace('/\A\+\+\+([0-9]+)\+\+\+\z/', '$1', str_replace('/', '', $compact)),
            'cur' => $compact,
            default => $value
        };
    }

    public function getConstraints(): array {
        $subtype = $this->getSubtype();
        if(!isset(self::LENGTHS[$subtype])) {
            return [];
        }

        return [
            'invalid_scor' => [
                'message'  => 'Value must be a valid structured creditor reference.',
                'function' => function($value) use($subtype) {
                    if(is_null($value)) {
                        return true;
                    }
                    if(!is_string($value) || strlen($value) > $this->length) {
                        return false;
                    }
                    return match($subtype) {
                        'iso' => preg_match('/\ARF([0-9]{2})([A-Za-z0-9]{1,21})\z/', $value, $parts)
                            && $parts[1] === self::isValidIso($parts[2]),
                        'bba' => preg_match('/\A([0-9]{10})([0-9]{2})\z/', $value, $parts)
                            && $parts[2] === self::isValidBba($parts[1]),
                        'cur' => substr($value, 0, 1) === self::isValidCur($value)
                    };
                }
            ]
        ];
    }

    private static function isValidIso(string $body): string {
        return sprintf('%02d', 98 - self::mod97(strtoupper($body).'RF00'));
    }

    private static function isValidBba(string $body): string {
        return sprintf('%02d', self::mod97($body) ?: 97);
    }

    /**
     * Return the expected first digit of a CUR reference, or null if its format is invalid.
     * For the seven-digit variant, the first digit is part of the payload.
     */
    private static function isValidCur(string $value): ?string {
        if(!preg_match('/\A(?:[0-9]{7}|[0-9]{9,14}|[0-9]{16})\z/', $value)) {
            return null;
        }
        $length = strlen($value);
        if($length === 7) {
            return $value[0];
        }
        // The variable-length variants encode the number of payload digits.
        if($length !== 16 && (int) $value[1] !== ($length - 2) % 10) {
            return null;
        }
        $body = substr($value, 1);
        $weights = [2, 4, 8, 5, 10, 9, 7, 3, 6, 1];
        $sum = 0;
        foreach(str_split(strrev($body)) as $index => $digit) {
            $sum += (int) $digit * $weights[$index % 10];
        }
        $check_digit = 11 - $sum % 11;
        return match($check_digit) {
            10 => '1',
            11 => '0',
            default => (string) $check_digit
        };
    }

    private static function mod97(string $value): int {
        $remainder = 0;
        foreach(str_split($value) as $char) {
            // Letters encode two decimal digits (A = 10 through Z = 35).
            $remainder = ctype_digit($char)
                ? ($remainder * 10 + (int) $char) % 97
                : ($remainder * 100 + ord($char) - 55) % 97;
        }
        return $remainder;
    }

    public function generateRandomValue(): ?string {
        $subtype = $this->getSubtype();
        $length = min($this->length, self::LENGTHS[$subtype] ?? 0);
        switch($subtype) {
            case 'iso':
                if($length >= 5) {
                    $body = self::randomDigits($length - 4);
                    return 'RF' . self::isValidIso($body).$body;
                }
                break;
            case 'bba':
                if($length === 12) {
                    $body = self::randomDigits(10);
                    return $body . self::isValidBba($body);
                }
                break;
            case 'cur':
                if($length === 16) {
                    $body = self::randomDigits(15);
                    return self::isValidCur('0'.$body) . $body;
                }
                if($length >= 9) {
                    $body_length = min($length, 14) - 2;
                    $body = ($body_length % 10).self::randomDigits($body_length);
                    return self::isValidCur('0'.$body) . $body;
                }
                if($length >= 7) {
                    return self::randomDigits(7);
                }
                break;
        }
        return null;
    }

    private static function randomDigits(int $length): string {
        $digits = '';
        for($index = 0; $index < $length; $index++) {
            $digits .= mt_rand(0, 9);
        }
        return $digits;
    }
}
