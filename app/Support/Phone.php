<?php

namespace App\Support;

class Phone
{
    /** Canonical local form, for example 0911223344. */
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $value);

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '251') && strlen($digits) === 12) {
            return '0'.substr($digits, 3);
        }

        if (strlen($digits) === 9 && in_array($digits[0], ['9', '7'], true)) {
            return '0'.$digits;
        }

        return $digits;
    }
}