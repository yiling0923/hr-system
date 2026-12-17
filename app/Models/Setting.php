<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A value HR can change (see config/hr.php for the defaults). */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /** The saved value, else the config default for "hr.settings.{key}". */
    public static function get(string $key): string
    {
        return (string) (static::whereKey($key)->value('value') ?? config("hr.settings.{$key}"));
    }

    public static function int(string $key): int
    {
        return (int) static::get($key);
    }

    public static function put(string $key, string|int $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => (string) $value]);
    }
}
