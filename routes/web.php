<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OrgChartController;
use App\Livewire\AuditHistory;
use App\Livewire\People;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1');
    // Demo mode only (HR_DEMO=true): sign in as any demo person with one click.
    Route::post('/demo-login/{employee}', [LoginController::class, 'demo'])->name('demo-login');
});

Route::middleware('auth')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/org-chart', OrgChartController::class)->name('org');
    Route::get('/people', People\Index::class)->name('people');
    Route::get('/people/{employee:code}', People\Show::class)->name('people.show');
    Route::get('/people/{employee:code}/edit', People\Edit::class)->name('people.edit');
    Route::get('/audit-history', AuditHistory::class)->name('audit');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});
