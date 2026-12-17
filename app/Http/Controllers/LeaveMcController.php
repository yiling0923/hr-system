<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use App\Support\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveMcController extends Controller
{
    /** A medical certificate: the person, their approver, HR, GM and CEO. */
    public function __invoke(LeaveRequest $leave): StreamedResponse
    {
        $me = Auth::user()->employee;
        abort_unless($leave->employee_id === $me->id || $me->seesAll() || $me->canApproveLeave($leave->employee), 403);
        abort_unless($leave->mc_path && Storage::disk('local')->exists($leave->mc_path), 404);
        Audit::record('MC Downloaded', $leave->code, $leave->employee->name, $leave->employee);

        return Storage::disk('local')->download($leave->mc_path, $leave->mc_name ?: 'mc.pdf');
    }
}
