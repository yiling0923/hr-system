<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Support\Announcements;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnnouncementFileController extends Controller
{
    /** The file attached to a notice: anyone the notice is for, and the people who post notices. */
    public function show(Announcement $announcement): StreamedResponse
    {
        $me = Auth::user()->employee;
        $mine = ! $announcement->removed_at && $announcement->isCurrent() && ($announcement->department_id === null || $announcement->department_id === $me->department_id);
        abort_unless(! $me->isSystem() && ($mine || Announcements::canPost($me)), 403);
        abort_unless($announcement->file_path && Storage::disk('local')->exists($announcement->file_path), 404);

        return Storage::disk('local')->response($announcement->file_path, $announcement->file_name ?: 'attachment', [], 'inline');
    }
}
