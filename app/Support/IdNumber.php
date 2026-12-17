<?php

namespace App\Support;

/** Malaysian IC and passport numbers: checking, tidying and reading the birth date. */
class IdNumber
{
    public const IC = 'ic';

    public const PASSPORT = 'passport';

    public static function digits(string $v): string
    {
        return preg_replace('/[\s-]/', '', $v);
    }

    /** 12 digits, a real birth date that is not in the future, and a non-zero place code. */
    public static function validIc(string $v): bool
    {
        $d = self::digits($v);
        if (! preg_match('/^\d{12}$/', $d) || (int) substr($d, 6, 2) === 0) {
            return false;
        }

        return self::dateFromIc($d) !== null;
    }

    public static function formatIc(string $v): string
    {
        $d = self::digits($v);

        return substr($d, 0, 6).'-'.substr($d, 6, 2).'-'.substr($d, 8);
    }

    /** Birth date from the first six digits (YYMMDD). Two-digit years up to this year are 20xx, the rest 19xx. */
    public static function dateFromIc(string $v): ?\Carbon\CarbonImmutable
    {
        $d = self::digits($v);
        if (! preg_match('/^\d{6}/', $d)) {
            return null;
        }
        $yy = (int) substr($d, 0, 2);
        $y = $yy <= (int) now()->format('y') ? 2000 + $yy : 1900 + $yy;
        $m = (int) substr($d, 2, 2);
        $day = (int) substr($d, 4, 2);
        if (! checkdate($m, $day, $y)) {
            return null;
        }
        $date = \Carbon\CarbonImmutable::create($y, $m, $day)->startOfDay();

        return $date->isFuture() ? null : $date;
    }

    public static function validPassport(string $v): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9]{6,12}$/', preg_replace('/\s+/', '', $v));
    }

    public static function formatPassport(string $v): string
    {
        return strtoupper(preg_replace('/\s+/', '', $v));
    }

    public static function mask(?string $v): string
    {
        if (! $v) {
            return '—';
        }

        return str_repeat('•', max(0, strlen($v) - 4)).substr($v, -4);
    }
}
