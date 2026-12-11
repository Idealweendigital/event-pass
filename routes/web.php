<?php

use App\Http\Controllers\Admin\EventController;
use App\Http\Controllers\Admin\GuestController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\InvitationDesignController;
use App\Http\Controllers\Admin\InvitationGenerationController;
use App\Http\Controllers\Admin\OperatorController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Operator\AttendanceController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'));
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->name('login.store')->middleware('throttle:login');
});
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', fn () => auth()->user()->isAdmin() ? redirect()->route('admin.events.index') : redirect()->route('operator.events'))->name('dashboard');
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::resource('events', EventController::class)->except('show');
        Route::get('/events/{event}/guests', [GuestController::class, 'index'])->name('guests.index');
        Route::post('/events/{event}/guests', [GuestController::class, 'store'])->name('guests.store');
        Route::put('/events/{event}/guests/{guest}', [GuestController::class, 'update'])->name('guests.update');
        Route::delete('/events/{event}/guests/{guest}', [GuestController::class, 'destroy'])->name('guests.destroy');
        Route::get('/events/{event}/guests/{guest}/qr', [GuestController::class, 'qr'])->name('guests.qr');
        Route::get('/events/{event}/guests/{guest}/invitation', [GuestController::class, 'invitation'])->name('guests.invitation');
        Route::get('/events/{event}/invitations/design', [InvitationDesignController::class, 'edit'])->name('invitations.design.edit');
        Route::post('/events/{event}/invitations/design', [InvitationDesignController::class, 'store'])->name('invitations.design.store');
        Route::get('/events/{event}/invitations/template', [InvitationDesignController::class, 'template'])->name('invitations.template');
        Route::post('/events/{event}/invitations/generate', [InvitationGenerationController::class, 'start'])->name('invitations.generate');
        Route::get('/events/{event}/invitations/generations/latest', [InvitationGenerationController::class, 'latest'])->name('invitations.generations.latest');
        Route::get('/events/{event}/invitations/generations/{run}/status', [InvitationGenerationController::class, 'status'])->name('invitations.generations.status');
        Route::post('/events/{event}/invitations/generations/{run}/cancel', [InvitationGenerationController::class, 'cancel'])->name('invitations.generations.cancel');
        Route::get('/events/{event}/invitations/generations/{run}/download', [InvitationGenerationController::class, 'download'])->name('invitations.download');
        Route::get('/events/{event}/import', [ImportController::class, 'create'])->name('import.create');
        Route::post('/events/{event}/import', [ImportController::class, 'store'])->name('import.store');
        Route::get('/guest-template', [ImportController::class, 'template'])->name('import.template');
        Route::get('/events/{event}/report', [ImportController::class, 'report'])->name('events.report');
        Route::get('/events/{event}/export', [ImportController::class, 'export'])->name('events.export');
        Route::get('/operators', [OperatorController::class, 'index'])->name('operators.index');
        Route::post('/operators', [OperatorController::class, 'store'])->name('operators.store');
        Route::put('/operators/{user}', [OperatorController::class, 'update'])->name('operators.update');
        Route::delete('/operators/{user}', [OperatorController::class, 'destroy'])->name('operators.destroy');
    });
    Route::middleware('role:operator')->prefix('operator')->name('operator.')->group(function () {
        Route::get('/events', [AttendanceController::class, 'index'])->name('events');
        Route::get('/events/{event}/scan', [AttendanceController::class, 'scan'])->name('scan');
        Route::post('/attendance', [AttendanceController::class, 'store'])->name('attendance.store');
    });
});
