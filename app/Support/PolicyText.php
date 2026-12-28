<?php

namespace App\Support;

use App\Models\Setting;

/** Editable policy wording (rules and notes). HR can change it; the built-in text is the starting point and can always be restored. */
class PolicyText
{
    /** @return list<array{t: ?string, x: string}> the saved items, else the built-in defaults */
    public static function items(string $key, array $default): array
    {
        $saved = Setting::whereKey('policy.'.$key)->value('value');
        $list = $saved ? json_decode($saved, true) : null;

        return is_array($list) && $list !== [] ? $list : $default;
    }

    public static function isCustom(string $key): bool
    {
        return Setting::whereKey('policy.'.$key)->exists();
    }

    public static function save(string $key, array $items): void
    {
        Setting::put('policy.'.$key, json_encode(array_values($items), JSON_UNESCAPED_UNICODE));
    }

    public static function reset(string $key): void
    {
        Setting::whereKey('policy.'.$key)->delete();
    }

    /** Safe HTML: text is escaped, {names} are replaced by current numbers, and **word** is bold. */
    public static function html(string $text, array $vars = []): string
    {
        $out = e($text);
        foreach ($vars as $k => $v) {
            $out = str_replace('{'.$k.'}', e((string) $v), $out);
        }

        return preg_replace('/\*\*(.+?)\*\*/s', '<b>$1</b>', $out);
    }
}
