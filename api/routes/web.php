<?php

use App\Http\Controllers\PasswordController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\WebAuthController;
use App\Http\Middleware\BlockInDemo;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => auth()->check() ? redirect('/dashboard') : Inertia::render('Welcome'));

// publik: halaman persetujuan estimasi; datanya diambil dari API bertoken
Route::get('/estimasi/{token}', fn (string $token) => Inertia::render('public/EstimateApproval', ['token' => $token]))->where('token', '[A-Za-z0-9]{64}');

Route::get('/status', fn () => Inertia::render('public/Status'));

Route::middleware('guest')->group(function () {
    Route::get('/masuk', [WebAuthController::class, 'create'])->name('login');
    Route::post('/masuk', [WebAuthController::class, 'store']);
    Route::get('/daftar', [RegisterController::class, 'create']);
    Route::post('/daftar', [RegisterController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/lupa-sandi', [PasswordController::class, 'forgot']);
    Route::post('/lupa-sandi', [PasswordController::class, 'sendLink'])->middleware(['throttle:5,1', BlockInDemo::class]);
    Route::get('/atur-ulang-sandi/{token}', [PasswordController::class, 'resetForm']);
    Route::post('/atur-ulang-sandi', [PasswordController::class, 'reset'])->middleware(['throttle:5,1', BlockInDemo::class]);
    Route::post('/masuk/demo', [WebAuthController::class, 'demo'])->middleware('throttle:30,1');
});

// Halaman hanya kerangka; data diambil dari API yang menegakkan izin per peran.
Route::middleware('auth')->group(function () {
    Route::get('/pesan', fn () => Inertia::render('messages/Index'));
    Route::get('/audit', fn () => Inertia::render('audit/Index'));
    Route::get('/akun', [PasswordController::class, 'account']);
    Route::post('/akun/sandi', [PasswordController::class, 'change'])->middleware(BlockInDemo::class);
    Route::post('/keluar', [WebAuthController::class, 'destroy']);
    Route::get('/dashboard', fn () => Inertia::render('Dashboard'));
    Route::get('/pelanggan', fn () => Inertia::render('customers/Index'));
    Route::get('/kendaraan/{id}', fn (int $id) => Inertia::render('vehicles/Show', ['id' => $id]))->whereNumber('id');
    Route::get('/order', fn () => Inertia::render('work-orders/Index'));
    Route::get('/order/{id}', fn (int $id) => Inertia::render('work-orders/Show', ['id' => $id]))->whereNumber('id');
    Route::get('/order/{id}/nota', fn (int $id) => Inertia::render('work-orders/Invoice', ['id' => $id]))->whereNumber('id');
    Route::get('/order/{id}/inspeksi', fn (int $id) => Inertia::render('work-orders/InspectionPrint', ['id' => $id]))->whereNumber('id');
    Route::get('/katalog', fn () => Inertia::render('catalog/Index'));
    Route::get('/pembelian', fn () => Inertia::render('inventory/PurchaseOrders'));
    Route::get('/pengingat', fn () => Inertia::render('reminders/Index'));
    Route::get('/staf', fn () => Inertia::render('staff/Index'));
    Route::get('/laporan', fn () => Inertia::render('reports/Daily'));
});
