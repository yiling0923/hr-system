<?php

namespace App\Support;

use App\Models\Setting;

/** Company details from the Settings page, with the old names as defaults. */
class Company
{
    private static ?array $cache = null;

    public static function forget(): void
    {
        self::$cache = null;
    }

    private static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $d = ['company_name' => 'LN Worldwide Resources', 'product_name' => 'LN HR', 'company_initials' => 'LN', 'company_tagline' => 'Worldwide Resources'];
        try {
            foreach ($d as $k => $v) {
                $d[$k] = trim((string) (Setting::whereKey($k)->value('value') ?? $v)) ?: $v;
            }
        } catch (\Throwable) {
        }

        return self::$cache = $d;
    }

    public static function name(): string
    {
        return self::all()['company_name'];
    }

    public static function product(): string
    {
        return self::all()['product_name'];
    }

    public static function initials(): string
    {
        return self::all()['company_initials'];
    }

    public static function tagline(): string
    {
        return self::all()['company_tagline'];
    }
}
