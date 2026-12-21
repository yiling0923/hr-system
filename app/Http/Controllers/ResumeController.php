<?php

namespace App\Http\Controllers;

use App\Models\Candidate;
use App\Support\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResumeController extends Controller
{
    /** Resumes sit on a private disk. Only people who may view the candidate can download one. */
    public function __invoke(Candidate $candidate): StreamedResponse
    {
        abort_unless(Auth::user()->employee->canViewCandidate($candidate), 403);
        abort_unless($candidate->resume_path && Storage::disk('local')->exists($candidate->resume_path), 404);
        Audit::record('Resume Opened', $candidate->code, $candidate->name);

        $name = $candidate->resume_name ?: 'resume.pdf';
        // a PDF opens in the browser; Word files cannot be shown there, so they download
        if (str_ends_with(strtolower($candidate->resume_path), '.pdf') || str_ends_with(strtolower($name), '.pdf')) {
            return Storage::disk('local')->response($candidate->resume_path, $name, ['Content-Type' => 'application/pdf'], 'inline');
        }

        return Storage::disk('local')->download($candidate->resume_path, $name);
    }
}
