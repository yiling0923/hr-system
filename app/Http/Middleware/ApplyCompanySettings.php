<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Applies the Settings page values for this request: time zone and working hours. */
class ApplyCompanySettings
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $tz = Setting::whereKey('timezone')->value('value');
            if ($tz && in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
                config(['app.timezone' => $tz]);
                date_default_timezone_set($tz);
            }
            foreach (['earliest', 'latest'] as $k) {
                if ($v = Setting::whereKey('work_'.$k)->value('value')) {
                    config(["hr.attendance.{$k}" => $v]);
                }
            }
            if ($v = Setting::whereKey('work_minutes')->value('value')) {
                config(['hr.attendance.required_minutes' => (int) $v]);
            }
        } catch (\Throwable) {
            // the settings table does not exist yet (before the first migration)
        }

        return $next($request);
    }
}
