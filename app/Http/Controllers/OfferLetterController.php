<?php

namespace App\Http\Controllers;

use App\Models\Candidate;
use App\Support\Audit;
use App\Support\OfferLetterPdf;
use Illuminate\Support\Facades\Auth;

class OfferLetterController extends Controller
{
    /** The latest offer letter as a PDF. It shows the salary, so only people who manage the candidate may open it. */
    public function __invoke(Candidate $candidate)
    {
        abort_unless(Auth::user()->employee->canManageCandidate($candidate), 403);
        $offer = $candidate->offer;
        abort_unless($offer, 404);
        Audit::record('Offer Letter Opened', $candidate->code, $candidate->name);

        return response(OfferLetterPdf::make($offer), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="offer-'.$candidate->code.'.pdf"']);
    }
}
