<?php

namespace App\Support;

use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\Employee;
use Illuminate\Support\Collection;

class Announcements
{
    /** HR, GM and CEO post and manage notices. */
    public static function canPost(Employee $me): bool
    {
        return ! $me->isSystem() && $me->seesAll();
    }

    /** The notices this person should see on the dashboard: current, for them, newest first, important ones on top. */
    public static function current(Employee $me): Collection
    {
        return Announcement::current()->for($me)->with('author')->get()
            ->sortByDesc(fn ($a) => [(int) $a->important, $a->created_at->timestamp])->values();
    }

    /** @return list<int> ids of the notices this person has ticked as read */
    public static function readIds(Employee $me): array
    {
        return AnnouncementRead::where('employee_id', $me->id)->pluck('announcement_id')->all();
    }

    public static function unread(Employee $me): Collection
    {
        if ($me->isSystem()) {
            return collect();
        }
        $read = self::readIds($me);

        return self::current($me)->reject(fn ($a) => in_array($a->id, $read, true))->values();
    }

    public static function unreadCount(Employee $me): int
    {
        return self::unread($me)->count();
    }

    public static function markRead(Employee $me, Announcement $a): void
    {
        if ($me->isSystem()) {
            return;
        }
        AnnouncementRead::firstOrCreate(['announcement_id' => $a->id, 'employee_id' => $me->id], ['read_at' => now()]);
    }
}
