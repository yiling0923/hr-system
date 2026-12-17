<?php

namespace App\Support;

class Phone
{
    /** Returns the number as 012-3456789 / 03-12345678, or null if it is not a Malaysian number. */
    public static function normalise(string $v): ?string
    {
        $d = preg_replace('/[\s\-().]/', '', $v);
        if (preg_match('/^\+?60/', $d)) {
            $d = '0'.preg_replace('/^\+?60/', '', $d);
        }
        if (preg_match('/^01\d{8,9}$/', $d)) {
            return substr($d, 0, 3).'-'.substr($d, 3);
        }
        if (preg_match('/^0[3-9]\d{7,8}$/', $d)) {
            return substr($d, 0, 2).'-'.substr($d, 2);
        }

        return null;
    }
}
