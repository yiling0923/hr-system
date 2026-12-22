<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InformationFormController;
use App\Http\Controllers\LeaveMcController;
use App\Livewire\OrgChart;
use App\Livewire\AuditHistory;
use App\Http\Controllers\ResumeController;
use App\Livewire\Attendance as AttendanceLw;
use App\Livewire\Benefits as BenefitsLw;
use App\Livewire\Claims as ClaimsLw;
use App\Http\Controllers\ClaimFileController;
use App\Http\Controllers\PayrollFileController;
use App\Livewire\Payroll as PayrollLw;
use App\Livewire\Approvals as ApprovalsLw;
use App\Http\Controllers\DocumentFileController;
use App\Livewire\Documents as DocumentsLw;
use App\Livewire\Staff as StaffLw;
use App\Livewire\Holidays;
use App\Livewire\Leave as LeaveLw;
use App\Livewire\Lifecycle;
use App\Livewire\Onboarding;
use App\Livewire\People;
use App\Livewire\Recruitment;
use Illuminate\Support\Facades\Route;

// the private form link works with or without a sign-in
Route::get('/form/{token}', StaffLw\InformationForm::class)->middleware('throttle:60,1')->name('staff.form');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/forgot-password', [\App\Http\Controllers\Auth\PasswordController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [\App\Http\Controllers\Auth\PasswordController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [\App\Http\Controllers\Auth\PasswordController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [\App\Http\Controllers\Auth\PasswordController::class, 'update'])->middleware('throttle:5,1')->name('password.update');
});

Route::middleware(['auth', \App\Http\Middleware\EnsureEmployeeIsActive::class])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/org-chart', OrgChart::class)->name('org');
    Route::get('/departments', \App\Livewire\Departments::class)->name('departments');
    Route::get('/announcements/{announcement}/file', [\App\Http\Controllers\AnnouncementFileController::class, 'show'])->name('announcements.file');
    Route::get('/announcements', \App\Livewire\Announcements\Index::class)->name('announcements');
    Route::get('/people', People\Index::class)->name('people');
    Route::get('/people/{employee:code}', People\Show::class)->name('people.show');
    Route::get('/people/{employee:code}/information', People\InformationForm::class)->name('people.information');
    Route::get('/people/{employee:code}/form', InformationFormController::class)->name('people.form');
Route::get('/people/{employee:code}/photo', \App\Http\Controllers\EmployeePhotoController::class)->name('people.photo');
    Route::get('/people/{employee:code}/edit', People\Edit::class)->name('people.edit');
    Route::get('/leave', LeaveLw\Index::class)->name('leave');
    Route::get('/leave/policy', fn () => view('leave.policy', ['me' => auth()->user()->employee]))->name('leave.policy');
    Route::get('/leave/{leave}/mc', LeaveMcController::class)->name('leave.mc');
    Route::get('/holidays', Holidays::class)->name('holidays');
    Route::get('/documents', DocumentsLw\Index::class)->name('documents');
    Route::get('/documents/templates/{template:slug}/{version?}', [DocumentFileController::class, 'template'])->whereNumber('version')->name('templates.download');
    Route::get('/documents/file/{document}', [DocumentFileController::class, 'document'])->name('documents.file');
    Route::get('/documents/{employee:code}', DocumentsLw\Person::class)->name('documents.person');
    Route::get('/approvals', ApprovalsLw\Index::class)->name('approvals');
    Route::get('/claims', ClaimsLw\Index::class)->name('claims');
    Route::get('/claims/{claim}/receipt', [ClaimFileController::class, 'receipt'])->name('claims.receipt');
    Route::get('/payroll', PayrollLw\Index::class)->name('payroll');
    Route::get('/payroll/{run:month}', PayrollLw\Show::class)->name('payroll.show');
    Route::get('/payroll/{run:month}/bank-file', [PayrollFileController::class, 'bank'])->name('payroll.bank');
    Route::get('/payroll/{run:month}/statutory', [PayrollFileController::class, 'statutory'])->name('payroll.statutory');
    Route::get('/payslips', PayrollLw\Payslips::class)->name('payslips');
    Route::get('/payslips/{line}', [PayrollFileController::class, 'payslip'])->name('payslip');
    Route::get('/benefits', BenefitsLw\Index::class)->name('benefits');
    Route::get('/benefits/visits/{visit}/letter', [ClaimFileController::class, 'letter'])->name('panel.letter');
    Route::get('/attendance', AttendanceLw\Index::class)->name('attendance');
    Route::get('/recruitment', Recruitment\Index::class)->name('recruitment');
    Route::get('/recruitment/candidates/create', Recruitment\CandidateForm::class)->name('candidates.create');
    Route::get('/recruitment/candidates/{candidate:code}', Recruitment\CandidateShow::class)->name('candidates.show');
    Route::get('/recruitment/candidates/{candidate:code}/edit', Recruitment\CandidateForm::class)->name('candidates.edit');
    Route::get('/recruitment/candidates/{candidate:code}/resume', ResumeController::class)->name('candidates.resume');
    Route::get('/recruitment/candidates/{candidate:code}/offer', \App\Http\Controllers\OfferLetterController::class)->name('candidates.offer');
    Route::get('/probation', Lifecycle\Index::class)->name('probation');
    Route::get('/onboarding', Onboarding\Index::class)->name('onboarding');
    Route::get('/permissions', \App\Livewire\Admin\Permissions::class)->name('permissions');
    Route::get('/settings/backups/{name}', [\App\Http\Controllers\BackupDownloadController::class, 'show'])->name('backups.download');
    Route::get('/settings', \App\Livewire\Admin\Settings::class)->name('settings');
    Route::get('/audit-history', AuditHistory::class)->name('audit');
    Route::get('/account/password', [\App\Http\Controllers\AccountPasswordController::class, 'edit'])->name('account.password');
    Route::post('/account/password', [\App\Http\Controllers\AccountPasswordController::class, 'update'])->middleware('throttle:6,1')->name('account.password.update');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});
