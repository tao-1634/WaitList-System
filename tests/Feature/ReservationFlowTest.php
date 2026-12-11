<?php

namespace Tests\Feature;

use App\Enums\GameType;
use App\Enums\ReservationStatus;
use App\Exceptions\TicketException;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 整理券のルール（ReservationService）のテスト。
 */
class ReservationFlowTest extends TestCase
{
    use RefreshDatabase;

    private ReservationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ReservationService::class);
    }

    private function reserve(GameType $game = GameType::Darts, int $partySize = 2): Reservation
    {
        return $this->service->create(User::factory()->create(), $game, $partySize);
    }

    public function test_整理券を発行すると順番待ちになり番号は連番になる(): void
    {
        $first = $this->reserve();
        $second = $this->reserve();

        $this->assertSame(ReservationStatus::Reserved, $first->status);
        $this->assertSame($first->id + 1, $second->id);
        $this->assertSame(0, $this->service->waitingAhead($first));
        $this->assertSame(1, $this->service->waitingAhead($second));
    }

    public function test_出店していないゲームの整理券は発行できない(): void
    {
        config(['ticket.games' => ['darts']]);

        $this->assertSame([GameType::Darts], GameType::enabled());
        $this->assertSame('ダーツ', GameType::shopName());

        $this->expectException(TicketException::class);
        $this->expectExceptionMessage('ビリヤードの整理券は受け付けていません。');
        $this->reserve(GameType::Billiards);
    }

    public function test_待ち組数はゲームごとに数える(): void
    {
        $this->reserve(GameType::Darts);
        $billiards = $this->reserve(GameType::Billiards);

        $this->assertSame(0, $this->service->waitingAhead($billiards));
    }

    public function test_1アカウントが同時に持てる整理券は1件だけ(): void
    {
        $user = User::factory()->create();
        $this->service->create($user, GameType::Darts, 1);

        $this->expectException(TicketException::class);
        $this->service->create($user, GameType::Billiards, 1);
    }

    public function test_d_bのユニーク制約でも二重予約を止める(): void
    {
        $user = User::factory()->create();
        $this->service->create($user, GameType::Darts, 1);

        // サービスのチェックを通らずに直接保存しても、DBが拒否することを確かめる
        $duplicate = new Reservation(['game_type' => GameType::Billiards, 'party_size' => 1]);
        $duplicate->user()->associate($user);
        $duplicate->applyStatus(ReservationStatus::Reserved);

        $this->expectException(UniqueConstraintViolationException::class);
        $duplicate->save();
    }

    public function test_人数が範囲外なら発行できない(): void
    {
        $this->expectException(TicketException::class);
        $this->reserve(partySize: (int) config('ticket.max_party_size') + 1);
    }

    public function test_呼び出しは番号の小さい順(): void
    {
        $first = $this->reserve();
        $this->reserve();

        $called = $this->service->callNext(GameType::Darts);

        $this->assertSame($first->id, $called->id);
        $this->assertSame(ReservationStatus::Calling, $called->status);
        $this->assertNotNull($called->called_at);
    }

    public function test_呼び出したお客様が来ていなくても空き台があれば次を呼び出せる(): void
    {
        config(['ticket.tables.darts' => 1]);

        $first = $this->reserve();
        $second = $this->reserve();
        $third = $this->reserve();

        // 台は1台。1組目がまだ来ていなくても、2組目・3組目を続けて呼び出せる
        $this->assertSame($first->id, $this->service->callNext(GameType::Darts)->id);
        $this->assertSame($second->id, $this->service->callNext(GameType::Darts)->id);
        $this->assertSame($third->id, $this->service->callNext(GameType::Darts)->id);

        $lane = $this->service->board()->firstWhere('game', GameType::Darts);
        $this->assertSame([$first->id, $second->id, $third->id], $lane['calling']->pluck('id')->all());
        $this->assertSame(1, $lane['free']);

        // 呼び出された順に関係なく、先に来た人が入店できる
        $this->assertSame(ReservationStatus::Entering, $this->service->checkIn($second->user->qr_token)->status);
    }

    public function test_ダーツとビリヤードは別々に呼び出せる(): void
    {
        $this->reserve(GameType::Darts);
        $this->reserve(GameType::Billiards);

        $this->service->callNext(GameType::Darts);
        $this->service->callNext(GameType::Billiards);

        $this->assertSame(2, Reservation::where('status', ReservationStatus::Calling)->count());
    }

    public function test_満台のときは呼び出せない(): void
    {
        config(['ticket.tables.billiards' => 1]);

        $playing = $this->reserve(GameType::Billiards);
        $this->reserve(GameType::Billiards);
        $this->service->callNext(GameType::Billiards);
        $this->service->checkIn($playing->user->qr_token);

        try {
            $this->service->callNext(GameType::Billiards);
            $this->fail('満台なのに呼び出せてしまった');
        } catch (TicketException $e) {
            $this->assertStringContainsString('満台', $e->getMessage());
        }

        // 退店すれば、次を呼び出せる
        $this->service->checkOut($playing);
        $this->assertSame(ReservationStatus::Calling, $this->service->callNext(GameType::Billiards)->status);
    }

    public function test_待っている人がいなければ呼び出せない(): void
    {
        $this->expectException(TicketException::class);
        $this->service->callNext(GameType::Darts);
    }

    public function test_呼び出し中の本人の_q_rだけ入店できる(): void
    {
        $reservation = $this->reserve();
        $this->service->callNext(GameType::Darts);

        $entered = $this->service->checkIn($reservation->user->qr_token);

        $this->assertSame(ReservationStatus::Entering, $entered->status);
        $this->assertNotNull($entered->checked_in_at);
    }

    public function test_まだ呼ばれていない人の_q_rはエラーになり_d_bは変わらない(): void
    {
        $called = $this->reserve();
        $waiting = $this->reserve();
        $this->service->callNext(GameType::Darts);

        try {
            $this->service->checkIn($waiting->user->qr_token);
            $this->fail('呼ばれていないのに入店できてしまった');
        } catch (TicketException $e) {
            $this->assertSame('まだ呼び出されていません。', $e->getMessage());
        }

        $this->assertSame(ReservationStatus::Reserved, $waiting->fresh()->status);
        $this->assertSame(ReservationStatus::Calling, $called->fresh()->status);
    }

    public function test_でたらめな_q_rはエラーになる(): void
    {
        $this->reserve();
        $this->service->callNext(GameType::Darts);

        $this->expectExceptionObject(new TicketException('無効なQRコードです。'));
        $this->service->checkIn('not-a-real-token');
    }

    public function test_整理番号の手入力でも入店できる(): void
    {
        $reservation = $this->reserve();
        $this->service->callNext(GameType::Darts);

        $entered = $this->service->checkIn((string) $reservation->id);

        $this->assertSame(ReservationStatus::Entering, $entered->status);
    }

    public function test_呼び出しから30分たつと不在になり次を呼べる(): void
    {
        $first = $this->reserve();
        $second = $this->reserve();
        $this->service->callNext(GameType::Darts);

        $this->travel(29)->minutes();
        $this->assertSame(0, $this->service->expireOverdueCalls());

        $this->travel(1)->minutes();
        $this->assertSame(1, $this->service->expireOverdueCalls());

        $first->refresh();
        $this->assertSame(ReservationStatus::Absence, $first->status);
        $this->assertNotNull($first->cancelled_at);
        $this->assertNull($first->active_user_id);

        $this->assertSame($second->id, $this->service->callNext(GameType::Darts)->id);
    }

    public function test_30分を過ぎた_q_rでは入店できない(): void
    {
        $reservation = $this->reserve();
        $this->service->callNext(GameType::Darts);
        $this->travel(31)->minutes();

        $this->expectException(TicketException::class);
        $this->service->checkIn($reservation->user->qr_token);
    }

    public function test_店舗が手動で不在にできる(): void
    {
        $reservation = $this->reserve();
        $this->service->callNext(GameType::Darts);

        $this->assertSame(ReservationStatus::Absence, $this->service->markAbsent($reservation)->status);
    }

    public function test_本人が取り消すと待ち組数が減る(): void
    {
        $first = $this->reserve();
        $second = $this->reserve();

        $cancelled = $this->service->cancel($first->user);

        $this->assertSame(ReservationStatus::Cancel, $cancelled->status);
        $this->assertNotNull($cancelled->cancelled_at);
        $this->assertSame(0, $this->service->waitingAhead($second));
    }

    public function test_入店後は取り消せない(): void
    {
        $reservation = $this->reserve();
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($reservation->user->qr_token);

        $this->expectException(TicketException::class);
        $this->service->cancel($reservation->user);
    }

    public function test_退店後はもう一度整理券を取れる(): void
    {
        $reservation = $this->reserve();
        $user = $reservation->user;
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($user->qr_token);

        $left = $this->service->checkOut($reservation);
        $this->assertSame(ReservationStatus::Leaving, $left->status);
        $this->assertNotNull($left->checked_out_at);

        $again = $this->service->create($user, GameType::Billiards, 1);
        $this->assertGreaterThan($reservation->id, $again->id);
    }

    public function test_プレイ中でない予約は退店にできない(): void
    {
        $this->expectException(TicketException::class);
        $this->service->checkOut($this->reserve());
    }

    public function test_受付時間外は発行できない(): void
    {
        config([
            'ticket.reception.always_open' => false,
            'ticket.reception.periods' => [['start' => '2026-12-18 10:00', 'end' => '2026-12-18 16:00']],
        ]);

        $this->travelTo('2026-12-18 09:59:59');
        try {
            $this->reserve();
            $this->fail('受付開始前なのに発行できてしまった');
        } catch (TicketException $e) {
            $this->assertStringContainsString('受付時間外', $e->getMessage());
        }

        $this->travelTo('2026-12-18 10:00:00');
        $this->assertSame(ReservationStatus::Reserved, $this->reserve()->status);

        $this->travelTo('2026-12-18 16:00:00');
        $this->expectException(TicketException::class);
        $this->reserve();
    }

    public function test_台が2台あれば1組プレイ中でも2組目を呼び出せる(): void
    {
        config(['ticket.tables.darts' => 2]);

        $first = $this->reserve();
        $second = $this->reserve();
        $this->reserve();

        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($first->user->qr_token);

        // 1組プレイ中・空き1台 → 呼び出せる
        $lane = $this->service->board()->firstWhere('game', GameType::Darts);
        $this->assertSame(1, $lane['playing']->count());
        $this->assertSame(1, $lane['free']);
        $this->assertTrue($lane['canCall']);
        $this->assertNull($lane['blockedReason']);

        $this->assertSame($second->id, $this->service->callNext(GameType::Darts)->id);
        $this->service->checkIn($second->user->qr_token);

        // 2組プレイ中 → 満台
        $lane = $this->service->board()->firstWhere('game', GameType::Darts);
        $this->assertSame(2, $lane['playing']->count());
        $this->assertSame(0, $lane['free']);
        $this->assertFalse($lane['canCall']);
        $this->assertStringContainsString('満台', $lane['blockedReason']);

        // 1組が退店 → また呼び出せる
        $this->service->checkOut($first);
        $lane = $this->service->board()->firstWhere('game', GameType::Darts);
        $this->assertSame(1, $lane['free']);
        $this->assertTrue($lane['canCall']);
    }

    public function test_呼び出せない理由が状況ごとに出る(): void
    {
        config(['ticket.tables.darts' => 1]);
        $lane = fn () => $this->service->board()->firstWhere('game', GameType::Darts);

        $this->assertStringContainsString('順番待ち', $lane()['blockedReason']);

        $first = $this->reserve();
        $second = $this->reserve();
        $this->reserve();
        $this->assertNull($lane()['blockedReason']);

        // 呼び出し中のお客様がいても、空き台があれば呼び出せる
        $this->service->callNext(GameType::Darts);
        $this->assertNull($lane()['blockedReason']);
        $this->assertSame(1, $lane()['free']);

        // 満台
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($second->user->qr_token);
        $this->assertStringContainsString('満台', $lane()['blockedReason']);

        // 台は空いたが、先に到着して待っているお客様がいる
        $this->service->checkIn($first->user->qr_token);
        $this->service->checkOut($second);
        $this->assertSame(1, $lane()['free']);
        $this->assertStringContainsString('到着済み', $lane()['blockedReason']);

        try {
            $this->service->callNext(GameType::Darts);
            $this->fail('到着済みのお客様がいるのに、次を呼び出せてしまった');
        } catch (TicketException $e) {
            $this->assertStringContainsString('到着済み', $e->getMessage());
        }
    }

    // ---- 遅れて来たお客様（到着済み）の扱い ----

    /**
     * 台が1台のダーツで、A・B・Cの順に整理券を取り、A・Bを呼び出して、Bが先に入店した状態を作る。
     * （A は呼び出されたが、まだ来ていない。$callAll が true なら、C も呼び出しておく）
     *
     * @return array{0: Reservation, 1: Reservation, 2: Reservation}
     */
    private function lateArrivalScene(bool $callAll = false): array
    {
        config(['ticket.tables.darts' => 1]);

        $a = $this->reserve();
        $b = $this->reserve();
        $c = $this->reserve();

        $this->service->callNext(GameType::Darts); // A
        $this->service->callNext(GameType::Darts); // B
        if ($callAll) {
            $this->service->callNext(GameType::Darts); // C
        }
        $this->service->checkIn($b->user->qr_token); // B が先に来て入店 → 満台

        return [$a, $b, $c];
    }

    public function test_遅れて来たお客様は満台なら到着済みになり期限が止まる(): void
    {
        [$a, $b] = $this->lateArrivalScene();

        $this->travel(20)->minutes();
        $arrived = $this->service->checkIn($a->user->qr_token);

        $this->assertSame(ReservationStatus::Arrived, $arrived->status);
        $this->assertNotNull($arrived->arrived_at);
        $this->assertNull($arrived->checked_in_at);
        $this->assertSame($a->user_id, $arrived->active_user_id); // 整理券は持ったまま
        $this->assertNull($arrived->callDeadline());              // 期限はもうない
        $this->assertSame(ReservationStatus::Entering, $b->fresh()->status);

        // 呼び出しから30分を過ぎても、不在にならない
        $this->travel(60)->minutes();
        $this->assertSame(0, $this->service->expireOverdueCalls());
        $this->assertSame(ReservationStatus::Arrived, $a->fresh()->status);

        // もう一度読み取っても、満台のあいだは到着済みのまま（到着時刻も変わらない）
        $again = $this->service->checkIn($a->user->qr_token);
        $this->assertSame(ReservationStatus::Arrived, $again->status);
        $this->assertTrue($arrived->arrived_at->equalTo($again->arrived_at));
    }

    public function test_到着済みのお客様は台が空いたら入店できる(): void
    {
        [$a, $b] = $this->lateArrivalScene();
        $this->service->checkIn($a->user->qr_token);

        // 満台のあいだは「入店させる」を押してもエラー
        try {
            $this->service->enter($a);
            $this->fail('満台なのに入店できてしまった');
        } catch (TicketException $e) {
            $this->assertStringContainsString('満台', $e->getMessage());
        }

        $this->service->checkOut($b);

        $entered = $this->service->enter($a);
        $this->assertSame(ReservationStatus::Entering, $entered->status);
        $this->assertNotNull($entered->checked_in_at);

        $lane = $this->service->board()->firstWhere('game', GameType::Darts);
        $this->assertSame([$a->id], $lane['playing']->pluck('id')->all());
        $this->assertTrue($lane['arrived']->isEmpty());
    }

    public function test_到着済みのお客様はもう一度_q_rを読んでも入店できる(): void
    {
        [$a, $b] = $this->lateArrivalScene();
        $this->service->checkIn($a->user->qr_token);
        $this->service->checkOut($b);

        $this->assertSame(ReservationStatus::Entering, $this->service->checkIn($a->user->qr_token)->status);
    }

    public function test_あとから到着した人は先に到着した人を追い越せない(): void
    {
        [$a, $b, $c] = $this->lateArrivalScene(callAll: true);

        // 満台のあいだに、C、A の順に到着
        $this->service->checkIn($c->user->qr_token);
        $this->travel(1)->minutes();
        $this->service->checkIn($a->user->qr_token);

        $lane = $this->service->board()->firstWhere('game', GameType::Darts);
        $this->assertSame([$c->id, $a->id], $lane['arrived']->pluck('id')->all()); // 到着した順

        $this->service->checkOut($b);

        // 台は空いたが、A は C より後に着いたので、まだ入れない（QRでもボタンでも）
        $this->assertSame(ReservationStatus::Arrived, $this->service->checkIn($a->user->qr_token)->status);
        try {
            $this->service->enter($a);
            $this->fail('先に到着した人を追い越して入店できてしまった');
        } catch (TicketException $e) {
            $this->assertStringContainsString('先に到着した', $e->getMessage());
        }

        $this->assertSame(ReservationStatus::Entering, $this->service->enter($c)->status);
        $this->assertSame(1, Reservation::where('status', ReservationStatus::Entering)->count());
    }

    public function test_到着済みの人がいるあいだは今来た人も台を先取りできない(): void
    {
        [$a, $b, $c] = $this->lateArrivalScene(callAll: true);
        $this->service->checkIn($a->user->qr_token); // A が到着（満台なので待つ）
        $this->service->checkOut($b);                // 台が空く

        // 空いた台は A のもの。今来た C は、入店ではなく到着済みになる
        $this->assertSame(ReservationStatus::Arrived, $this->service->checkIn($c->user->qr_token)->status);
        $this->assertSame(ReservationStatus::Entering, $this->service->checkIn($a->user->qr_token)->status);
    }

    public function test_台が2台なら到着済みの人数ぶんだけ台を取っておく(): void
    {
        config(['ticket.tables.darts' => 2]);

        $reservations = collect(range(1, 5))->map(fn () => $this->reserve());
        foreach (range(1, 4) as $i) {
            $this->service->callNext(GameType::Darts);
        }
        [$a, $b, $c, $d, $e] = $reservations->all();

        $this->service->checkIn($a->user->qr_token);
        $this->service->checkIn($b->user->qr_token); // 2台とも埋まる
        $this->service->checkIn($c->user->qr_token); // 到着済み
        $this->service->checkOut($a);                // 1台空く → C のぶん

        $lane = $this->service->board()->firstWhere('game', GameType::Darts);
        $this->assertSame(1, $lane['free']);
        $this->assertFalse($lane['canCall']);

        $this->service->checkOut($b);                // 2台空く → 1台は C のぶん、もう1台は自由
        $lane = $this->service->board()->firstWhere('game', GameType::Darts);
        $this->assertTrue($lane['canCall']);
        $this->assertSame($e->id, $this->service->callNext(GameType::Darts)->id);

        // D（呼び出し中）は、C のぶんを残した1台に入れる
        $this->assertSame(ReservationStatus::Entering, $this->service->checkIn($d->user->qr_token)->status);
        // これで C のぶんの1台だけが残る。E は到着済みになる
        $this->assertSame(ReservationStatus::Arrived, $this->service->checkIn($e->user->qr_token)->status);
        $this->assertSame(ReservationStatus::Entering, $this->service->enter($c)->status);
        $this->assertSame(2, Reservation::where('status', ReservationStatus::Entering)->count());
    }

    public function test_到着済みのお客様は店舗が不在にできるが本人は取り消せない(): void
    {
        [$a, , $c] = $this->lateArrivalScene(callAll: true);
        $this->service->checkIn($a->user->qr_token);
        $this->service->checkIn($c->user->qr_token);
        $this->assertSame(ReservationStatus::Arrived, $a->fresh()->status);
        $this->assertSame(ReservationStatus::Arrived, $c->fresh()->status);

        // 本人は取り消せない（台を取っておいているため）
        try {
            $this->service->cancel($c->user);
            $this->fail('到着済みなのに、本人が取り消せてしまった');
        } catch (TicketException $e) {
            $this->assertStringContainsString('到着の確認後は取り消せません', $e->getMessage());
        }
        $this->assertSame(ReservationStatus::Arrived, $c->fresh()->status);

        // 店舗は不在にできる（帰ってしまったときなど）
        $this->assertSame(ReservationStatus::Absence, $this->service->markAbsent($a)->status);
        $this->assertNull($a->user->activeReservation()->first());
        $this->assertSame([$c->id], $this->service->board()->firstWhere('game', GameType::Darts)['arrived']->pluck('id')->all());
    }

    public function test_呼び出し中は本人が取り消せる(): void
    {
        $reservation = $this->reserve();
        $this->service->callNext(GameType::Darts);

        $this->assertSame(ReservationStatus::Cancel, $this->service->cancel($reservation->user)->status);
    }

    public function test_到着済みのあいだは新しい整理券を取れない(): void
    {
        [$a] = $this->lateArrivalScene();
        $this->service->checkIn($a->user->qr_token);

        $this->expectException(TicketException::class);
        $this->service->create($a->user, GameType::Billiards, 1);
    }

    public function test_到着済みでないお客様は入店させるボタンでは入れない(): void
    {
        $reservation = $this->reserve();
        $this->service->callNext(GameType::Darts);

        $this->expectException(TicketException::class);
        $this->service->enter($reservation);
    }
}
