<?php

namespace App\Support;

use App\Models\PublicHoliday;
use Carbon\CarbonImmutable;

/** Working days: weekends and public holidays are skipped for leave and attendance. */
class WorkCalendar
{
    /** @var array<string, string>|null date => name */
    private static ?array $holidays = null;

    public static function forget(): void
    {
        self::$holidays = null;
    }

    /** @return array<string, string> */
    public static function holidays(): array
    {
        return self::$holidays ??= PublicHoliday::pluck('name', 'date')->mapWithKeys(fn ($n, $d) => [substr((string) $d, 0, 10) => $n])->all();
    }

    public static function holidayName($date): ?string
    {
        return self::holidays()[CarbonImmutable::parse($date)->format('Y-m-d')] ?? null;
    }

    public static function isWorkday($date): bool
    {
        $d = CarbonImmutable::parse($date);

        return ! $d->isWeekend() && self::holidayName($d) === null;
    }

    /** @return list<CarbonImmutable> the working days from..to, both included */
    public static function workingDays($from, $to): array
    {
        $out = [];
        for ($d = CarbonImmutable::parse($from)->startOfDay(), $end = CarbonImmutable::parse($to)->startOfDay(); $d->lte($end); $d = $d->addDay()) {
            if (self::isWorkday($d)) {
                $out[] = $d;
            }
        }

        return $out;
    }

    public static function countDays($from, $to, ?string $half = null): float
    {
        $n = count(self::workingDays($from, $to));

        return $half ? ($n ? 0.5 : 0.0) : (float) $n;
    }
}
