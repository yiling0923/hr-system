<?php

namespace App\Support;

class Text
{
    /** Title Case for what people type ("wash teeth" becomes "Wash Teeth"); words already in capitals ("RM", "KL", "HR") and words with digits stay as they are. */
    public static function title(?string $s): string
    {
        $s = trim((string) $s);

        return preg_replace_callback("/[\\p{L}\\p{N}][\\p{L}\\p{N}'’.]*/u", function ($m) {
            $w = $m[0];
            if (preg_match('/\d/', $w) || (mb_strtoupper($w) === $w && mb_strlen($w) > 1)) {
                return $w;
            }

            return mb_strtoupper(mb_substr($w, 0, 1)).mb_strtolower(mb_substr($w, 1));
        }, $s) ?? $s;
    }
}
