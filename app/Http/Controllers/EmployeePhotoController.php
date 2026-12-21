<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Support\Facades\Storage;

class EmployeePhotoController extends Controller
{
    /** A profile picture, for any signed-in person (avatars show everywhere). */
    public function __invoke(Employee $employee)
    {
        abort_unless($employee->photo_path && Storage::disk('local')->exists($employee->photo_path), 404);

        return Storage::disk('local')->response($employee->photo_path, null, ['Cache-Control' => 'private, max-age=300']);
    }
}
