<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Support\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InformationFormController extends Controller
{
    /** The signed form scan: HR, GM and CEO only (the GM not for the CEO's record). */
    public function __invoke(Employee $employee): StreamedResponse
    {
        $me = Auth::user()->employee;
        abort_unless($me->seesAll() && $me->canSeeSensitive($employee), 403);
        $d = $employee->details;
        abort_unless($d?->form_path && Storage::disk('local')->exists($d->form_path), 404);
        Audit::record('Signed Form Downloaded', $employee->name, null, $employee);

        $name = str_starts_with((string) $d->form_name, 'Signed online') ? $employee->code.'-information-form.pdf' : ($d->form_name ?: 'signed-form.pdf');

        return Storage::disk('local')->download($d->form_path, $name);
    }
}
