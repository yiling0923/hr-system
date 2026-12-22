<?php

namespace App\Http\Controllers;

use App\Models\Claim;
use App\Models\PanelVisit;
use App\Support\Audit;
use App\Support\Claims;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClaimFileController extends Controller
{
    /** A claim receipt: the owner, the people who handle it, HR, GM and CEO. */
    public function receipt(Claim $claim): StreamedResponse
    {
        $me = Auth::user()->employee;
        abort_unless(Claims::canSee($me, $claim), 403);
        abort_unless($claim->receipt_path && Storage::disk('local')->exists($claim->receipt_path), 404);
        Audit::record('Receipt Opened', $claim->code, $claim->employee->name, $claim->employee);

        return Storage::disk('local')->response($claim->receipt_path, $claim->receipt_name ?: 'receipt.pdf', [], 'inline');
    }

    /** The panel's official letter for a further check-up or test: the person and HR, GM, CEO. */
    public function letter(PanelVisit $visit): StreamedResponse
    {
        $me = Auth::user()->employee;
        abort_unless($visit->employee_id === $me->id || $me->seesAll(), 403);
        abort_unless($visit->letter_path && Storage::disk('local')->exists($visit->letter_path), 404);
        Audit::record('Panel Letter Opened', $visit->employee->code, $visit->employee->name, $visit->employee);

        return Storage::disk('local')->response($visit->letter_path, $visit->letter_name ?: 'letter.pdf', [], 'inline');
    }
}
