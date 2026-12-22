<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Support\Backup;
use Illuminate\Support\Facades\Auth;

class BackupDownloadController extends Controller
{
    /** A backup holds every record, so only people who can open Settings may download one, and each download is recorded. */
    public function show(string $name)
    {
        $me = Auth::user()->employee;
        abort_unless($me->canOpenAdmin(), 403);
        $path = Backup::path($name);
        abort_unless($path, 404);
        Audit::record('Backup Downloaded', $name, $me->name);

        return response()->download($path, $name);
    }
}
