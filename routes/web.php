<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth;
use App\Http\Controllers\BillController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\FakeGatewayController;
use App\Http\Controllers\My;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\ResidentVerificationController;
use App\Http\Controllers\Staff;
use App\Http\Controllers\Treasury;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// Public
Route::controller(PublicController::class)->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('/services', 'services')->name('services');
    Route::get('/services/{service}', 'service')->name('service');
    Route::get('/charter', 'charter')->name('charter');
    Route::get('/news', 'news')->name('news');
    Route::get('/news/{announcement}', 'announcement')->whereNumber('announcement')->name('announcement');
    Route::get('/track', 'track')->name('track');
    Route::post('/track', 'trackResult')->middleware('throttle:lookup')->name('track.result');
    Route::view('/contact', 'public.contact')->name('contact');
    Route::view('/help', 'public.help')->name('help');
    Route::view('/privacy', 'public.privacy')->name('privacy');
    Route::view('/terms', 'public.terms')->name('terms');
});

// Bills and payments
Route::controller(BillController::class)->group(function () {
    Route::get('/pay/{service}', 'lookup')->name('bill.lookup');
    Route::post('/pay/{service}', 'find')->middleware('throttle:lookup')->name('bill.find');
    Route::get('/bills/{bill}', 'show')->whereUuid('bill')->name('bill');
    Route::post('/bills/{bill}/pay', 'pay')->whereUuid('bill')->middleware('throttle:lookup')->name('bill.pay');
});
Route::post('/webhooks/payments', WebhookController::class)->middleware('throttle:300,1')->name('webhooks.payments');
Route::controller(FakeGatewayController::class)->middleware('signed')->group(function () {
    Route::get('/fake-gateway/{payment}', 'show')->whereUuid('payment')->name('fake-gateway.show');
    Route::post('/fake-gateway/{payment}', 'send')->whereUuid('payment')->name('fake-gateway.send');
});

// Accounts
Route::middleware('guest')->group(function () {
    Route::get('/register', [Auth\RegisterController::class, 'create'])->name('register');
    Route::post('/register', [Auth\RegisterController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/login', [Auth\LoginController::class, 'create'])->name('login');
    Route::post('/login', [Auth\LoginController::class, 'store']);
    Route::get('/staff/login', [Auth\StaffLoginController::class, 'create'])->name('staff.login');
    Route::post('/staff/login', [Auth\StaffLoginController::class, 'store']);
    Route::get('/staff/two-step', [Auth\StaffLoginController::class, 'code'])->name('staff.code');
    Route::post('/staff/two-step', [Auth\StaffLoginController::class, 'verify']);
    Route::get('/forgot-password', [Auth\PasswordController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [Auth\PasswordController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [Auth\PasswordController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [Auth\PasswordController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
});
Route::post('/logout', [Auth\LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::get('/documents/{document}', [DocumentController::class, 'open'])->middleware('auth')->whereUuid('document')->name('document');
Route::get('/documents/{document}/file', [DocumentController::class, 'file'])->middleware(['auth', 'signed'])->whereUuid('document')->name('document.file');

// Residents
Route::middleware('role:resident')->group(function () {
    Route::get('/verify', [Auth\VerifyController::class, 'show'])->name('verify');
    Route::post('/verify', [Auth\VerifyController::class, 'check'])->middleware('throttle:account');
    Route::post('/verify/send', [Auth\VerifyController::class, 'send'])->middleware('throttle:account')->name('verify.send');

    Route::middleware('contact')->group(function () {
        Route::get('/apply/{service}', [My\RequestController::class, 'create'])->name('apply');
        Route::prefix('my')->name('my.')->group(function () {
            Route::get('/', [My\AccountController::class, 'overview'])->name('home');
            Route::get('/requests', [My\RequestController::class, 'index'])->name('requests');
            Route::get('/requests/{reference}', [My\RequestController::class, 'show'])->name('request');
            Route::get('/requests/{reference}/fix', [My\RequestController::class, 'fix'])->name('fix');
            Route::get('/payments', [My\AccountController::class, 'payments'])->name('payments');
            Route::get('/documents', [My\AccountController::class, 'documents'])->name('documents');
            Route::get('/notifications', [My\AccountController::class, 'notifications'])->name('notifications');
            Route::post('/notifications', [My\AccountController::class, 'readAll']);
            Route::get('/profile', [My\ProfileController::class, 'edit'])->name('profile');
            Route::put('/profile', [My\ProfileController::class, 'update']);
            Route::put('/password', [My\ProfileController::class, 'password'])->middleware('throttle:account')->name('password');
        });
    });
});

// Office staff
Route::middleware('role:staff')->prefix('staff')->name('staff.')->controller(Staff\RequestController::class)->group(function () {
    Route::get('/', 'overview')->name('home');
    Route::get('/requests', 'index')->name('requests');
    Route::get('/requests/{reference}', 'show')->name('request');
    Route::post('/requests/{reference}', 'decide')->name('decide');
});
Route::middleware('role:staff,admin')->controller(ResidentVerificationController::class)->group(function () {
    Route::get('/residents', 'index')->name('residents');
    Route::post('/residents/{resident}/verify', 'verify')->name('residents.verify');
});

// Treasury
Route::middleware('role:treasury')->prefix('treasury')->name('treasury.')->group(function () {
    Route::get('/', [Treasury\BillController::class, 'index'])->name('home');
    Route::get('/bills/{bill}', [Treasury\BillController::class, 'show'])->whereUuid('bill')->name('bill');
    Route::post('/bills/{bill}', [Treasury\BillController::class, 'record'])->whereUuid('bill');
    Route::get('/import', [Treasury\ImportController::class, 'create'])->name('import');
    Route::post('/import', [Treasury\ImportController::class, 'store']);
    Route::get('/daily', [Treasury\DailyController::class, 'show'])->name('daily');
    Route::get('/daily.csv', [Treasury\DailyController::class, 'export'])->name('daily.csv');
    Route::post('/daily', [Treasury\DailyController::class, 'compare']);
});

// Administrators
Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [Admin\OverviewController::class, 'index'])->name('home');
    Route::get('/audit', [Admin\OverviewController::class, 'audit'])->name('audit');
    Route::resource('staff', Admin\StaffController::class)->only(['index', 'store', 'update'])->parameters(['staff' => 'user']);
    Route::post('/staff/{user}/reset', [Admin\StaffController::class, 'reset'])->name('staff.reset');
    Route::resource('services', Admin\ServiceController::class)->only(['index', 'edit', 'update']);
    Route::resource('announcements', Admin\AnnouncementController::class)->only(['index', 'store', 'destroy']);
});
