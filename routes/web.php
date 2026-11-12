<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\Staff\QueueController;
use App\Http\Controllers\Staff\ScanController;
use Illuminate\Support\Facades\Route;

// トップページ。未ログインなら登録画面へ、ログイン済みなら自分の画面へ。
Route::get('/', function () {
    return match (true) {
        auth()->guest() => redirect()->route('register'),
        auth()->user()->isStaff() => redirect()->route('staff.index'),
        default => redirect()->route('dashboard'),
    };
})->name('home');

// ---- 未ログインの人だけ ----
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    // throttle:30,1 = 同じIPアドレスから1分に30回まで。
    // 学校のWi-Fiでは全員が同じIPに見えることがあるので、厳しくしすぎない。
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:30,1');

    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// ---- 参加者 ----
Route::middleware(['auth', 'guest.role'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'show'])->name('dashboard');
    Route::get('/dashboard/status', [DashboardController::class, 'status'])->name('dashboard.status');

    Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
    Route::post('/reservations/cancel', [ReservationController::class, 'cancel'])->name('reservations.cancel');
});

// ---- 店舗スタッフ ----
Route::middleware(['auth', 'staff'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('/', [QueueController::class, 'index'])->name('index');
    Route::get('/board', [QueueController::class, 'board'])->name('board');
    Route::post('/call/{game}', [QueueController::class, 'call'])->name('call');
    Route::post('/reservations/{reservation}/checkout', [QueueController::class, 'checkOut'])->name('checkout');
    Route::post('/reservations/{reservation}/absent', [QueueController::class, 'absent'])->name('absent');

    Route::get('/scan', [ScanController::class, 'show'])->name('scan');
    Route::post('/checkin', [ScanController::class, 'store'])->name('checkin');
});
