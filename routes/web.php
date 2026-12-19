<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CallScreenController;
use App\Http\Controllers\CompanionController;
use App\Http\Controllers\DartDisplayController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\Staff\QueueController;
use App\Http\Controllers\Staff\RankingController as StaffRankingController;
use App\Http\Controllers\Staff\ScanController;
use App\Http\Controllers\Staff\ScoreController;
use App\Http\Controllers\Staff\SummaryController;
use Illuminate\Support\Facades\Route;

// トップページ。未ログインならアカウント作成へ、ログイン済みなら自分の画面へ。
Route::get('/', function () {
    return match (true) {
        auth()->guest() => redirect()->route('register'),
        auth()->user()->isStaff() => redirect()->route('staff.index'),
        default => redirect()->route('dashboard'),
    };
})->name('home');

// ---- 誰でも（ログインなし） ----
// 店の外に置くiPadに映す、呼び出し中の番号だけの画面（閲覧専用）。
// 外の端末にスタッフの権限を残さないために、あえてログインなしで開けるようにしている（CallScreenController 参照）。
// 出すのはゲームの種類と整理券の番号だけ。
// データは3秒おき（1台で1分20回）に取りに来る。学校のWi-Fiでは何台も同じIPに見えるので、1分240回（12台ぶん）までにしておく。
Route::get('/calls', [CallScreenController::class, 'show'])->name('calls.screen');
Route::get('/calls/data', [CallScreenController::class, 'data'])->middleware('throttle:240,1')->name('calls.data');

// 電源が入らないダーツ台の横に置く、点数の表示画面（閲覧専用）。スタッフが盤タップで入れた投げを、数秒おきに映す。
// /calls と同じ理由でログインなしにしているが、URLにはスタッフのスコア入力画面にだけ出る署名が要る（DartDisplayController 参照）。
// データは2秒おき（1台で1分30回）。同じIPに何台か見えても足りるように、1分120回まで。
Route::middleware('signed:relative')->group(function () {
    Route::get('/darts/display', [DartDisplayController::class, 'show'])->name('darts.display');
    Route::get('/darts/display/data', [DartDisplayController::class, 'data'])->middleware('throttle:120,1')->name('darts.display.data');
});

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

    Route::get('/ranking', [RankingController::class, 'show'])->name('ranking');

    Route::get('/reservations/create', [ReservationController::class, 'create'])->name('reservations.create');
    Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
    Route::post('/reservations/cancel', [ReservationController::class, 'cancel'])->name('reservations.cancel');

    // 同行者。/join/{token} は、代表者のマイページに出る「同行者用QRコード」の中身
    Route::get('/join/{token}', [CompanionController::class, 'show'])->name('companions.show');
    Route::post('/join/{token}', [CompanionController::class, 'store'])->name('companions.store');
    Route::post('/companions/leave', [CompanionController::class, 'leave'])->name('companions.leave');
    Route::delete('/companions/{companion}', [CompanionController::class, 'remove'])->name('companions.remove');
});

// ---- 店舗スタッフ ----
Route::middleware(['auth', 'staff'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('/', [QueueController::class, 'index'])->name('index');
    Route::get('/board', [QueueController::class, 'board'])->name('board');
    Route::post('/call/{game}', [QueueController::class, 'call'])->name('call');
    Route::post('/reservations/{reservation}/enter', [QueueController::class, 'enter'])->name('enter');
    Route::post('/reservations/{reservation}/checkout', [QueueController::class, 'checkOut'])->name('checkout');
    Route::post('/reservations/{reservation}/table', [QueueController::class, 'moveTable'])->name('table');
    Route::post('/reservations/{reservation}/extend', [QueueController::class, 'extend'])->name('extend');
    Route::post('/reservations/{reservation}/hold', [QueueController::class, 'hold'])->name('hold');
    Route::post('/reservations/{reservation}/absent', [QueueController::class, 'absent'])->name('absent');
    Route::post('/reservations/{reservation}/reduce', [QueueController::class, 'reduceParty'])->name('reduce');
    Route::post('/reservations/{reservation}/members/{member}/checkout', [QueueController::class, 'checkOutMember'])->name('members.checkout');

    Route::get('/scan', [ScanController::class, 'show'])->name('scan');
    // スキャンのためだけの画面（カメラを画面いっぱいに出す。ヘッダーやメニューは出さない）
    Route::get('/scan/full', [ScanController::class, 'full'])->name('scan.full');
    Route::post('/checkin', [ScanController::class, 'store'])->name('checkin');
    // 照合の画面で、プレイ中のお客様の会員証QRを読んだとき「退店にする」を押す
    Route::post('/scan/checkout/{reservation}', [ScanController::class, 'checkOut'])->name('scan.checkout');

    // ダーツのスコア入力
    Route::get('/scores', [ScoreController::class, 'index'])->name('scores.index');
    Route::post('/scores', [ScoreController::class, 'store'])->name('scores.store');
    Route::post('/scores/player', [ScoreController::class, 'player'])->name('scores.player');
    // 盤タップで入れた投げを、台の横の表示画面に送る（表示だけ。記録は「記録する」で保存する）
    Route::post('/scores/display', [DartDisplayController::class, 'update'])->middleware('throttle:240,1')->name('scores.display');
    Route::get('/scores/{score}/edit', [ScoreController::class, 'edit'])->name('scores.edit');
    Route::put('/scores/{score}', [ScoreController::class, 'update'])->name('scores.update');
    Route::delete('/scores/{score}', [ScoreController::class, 'destroy'])->name('scores.destroy');

    // ダーツのランキング（全員の一覧）。集計ページには上位だけを出す
    Route::get('/ranking', [StaffRankingController::class, 'index'])->name('ranking');
    // プロジェクターに映すランキング（大きな文字・自動で更新）
    Route::get('/ranking/screen', [StaffRankingController::class, 'screen'])->name('ranking.screen');
    Route::get('/ranking/screen/data', [StaffRankingController::class, 'screenData'])->name('ranking.screen-data');

    // 集計
    Route::get('/summary', [SummaryController::class, 'index'])->name('summary');
    Route::get('/summary/ranking.csv', [SummaryController::class, 'rankingCsv'])->name('summary.ranking-csv');
    Route::get('/summary/scores.csv', [SummaryController::class, 'scoresCsv'])->name('summary.scores-csv');
});
