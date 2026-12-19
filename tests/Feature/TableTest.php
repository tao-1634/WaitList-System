<?php

namespace Tests\Feature;

use App\Enums\GameType;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * どの台にどの組がいるか（入店のときに台を割り当てる・店舗画面で台を付け替える）のテスト。
 */
class TableTest extends TestCase
{
    use RefreshDatabase;

    private ReservationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ReservationService::class);
        config(['ticket.games' => ['darts', 'minigame'], 'ticket.tables.darts' => 4, 'ticket.tables.billiards' => 2]);
    }

    /** 1人の整理券を作って、呼び出して、入店させる */
    private function enter(string $nickname, GameType $game = GameType::Darts): Reservation
    {
        $reservation = $this->service->create(User::factory()->create(['nickname' => $nickname]), $game, 1);
        $this->service->callNext($game);
        $this->service->checkIn($reservation->user->qr_token);

        return $reservation->fresh();
    }

    private function actingAsStaff(): void
    {
        $this->actingAs(User::factory()->staff()->create());
    }

    public function test_入店した順に空いている台の小さい番号から割り当てて退店した台を次の組が使う(): void
    {
        $a = $this->enter('あ');
        $b = $this->enter('い');
        $c = $this->enter('う');
        $this->assertSame([1, 2, 3], [$a->table_no, $b->table_no, $c->table_no]);

        // 台2が空いたら、次の組は台2（台4より小さい番号）
        $this->service->checkOut($b);
        $this->assertSame(2, $this->enter('え')->table_no);
        // 退店した組にも、遊んだ台の記録が残る
        $this->assertSame(2, $b->fresh()->table_no);

        // ゲームごとに別に数える（ビリヤードは台1から）
        $this->assertSame(1, $this->enter('お', GameType::Billiards)->table_no);
    }

    public function test_満台で到着済みになった組は台が空いて入店したときに台が決まる(): void
    {
        config(['ticket.tables.darts' => 1]);
        $a = $this->enter('あ');
        // 満台だと呼び出せないので、いったん台を2つにして呼び出してから1つに戻す（呼び出したあとに台が埋まった状態を作る）
        $b = $this->service->create(User::factory()->create(['nickname' => 'い']), GameType::Darts, 1);
        config(['ticket.tables.darts' => 2]);
        $this->service->callNext(GameType::Darts);
        config(['ticket.tables.darts' => 1]);
        $this->service->checkIn($b->user->qr_token);
        $b->refresh();
        $this->assertSame(1, $a->table_no);
        $this->assertNull($b->table_no, '到着済み（台待ち）のあいだは台が決まらない');

        $this->service->checkOut($a);
        $this->service->enter($b);
        $this->assertSame(1, $b->fresh()->table_no);
    }

    public function test_店舗画面に台ごとの組と空き台が出て照合の画面にも台が出る(): void
    {
        $a = $this->enter('あいこ');
        $this->actingAsStaff();

        $this->get('/staff/board')->assertOk()
            ->assertSeeInOrder(['台1', "{$a->id}番", 'あいこ', '台2', '空き', '台3', '空き', '台4', '空き'])
            ->assertSee("#playing-{$a->id}", false)
            ->assertSee("id=\"playing-{$a->id}\"", false)
            ->assertSee(route('staff.table', $a), false);

        // 照合の画面（スキャン）にも、案内する台を大きく出す
        $guest = User::factory()->create(['nickname' => 'いちろう']);
        $ticket = $this->service->create($guest, GameType::Darts, 1);
        $this->service->callNext(GameType::Darts);
        $this->postJson('/staff/checkin', ['code' => $guest->qr_token])->assertOk()
            ->assertJson(['result' => 'entered', 'message' => 'いちろう様 いらっしゃいませ　台2へどうぞ', 'table' => 2]);
        $this->assertSame(2, $ticket->fresh()->table_no);
    }

    public function test_空いている台へ付け替えられてほかの組がいる台なら入れ替えになる(): void
    {
        $a = $this->enter('あ');
        $b = $this->enter('い');
        $this->actingAsStaff();

        // 空いている台4へ
        $this->post(route('staff.table', $a), ['table_no' => 4])->assertRedirect(route('staff.index'))
            ->assertSessionHas('status', "{$a->id}番を台4にしました。");
        $this->assertSame(4, $a->fresh()->table_no);

        // 台2（い がいる）を選ぶと、い は あ がいた台4になる
        $this->post(route('staff.table', $a), ['table_no' => 2])
            ->assertSessionHas('status', "{$a->id}番を台2にしました。台2にいた{$b->id}番は台4になりました。");
        $this->assertSame(2, $a->fresh()->table_no);
        $this->assertSame(4, $b->fresh()->table_no);

        // 台の範囲の外・数字でない値は止める
        $this->post(route('staff.table', $a), ['table_no' => 5])->assertSessionHasErrors('ticket');
        $this->post(route('staff.table', $a), ['table_no' => 'abc'])->assertSessionHasErrors('ticket');
        $this->assertSame(2, $a->fresh()->table_no);

        // 退店したあとは付け替えられない
        $this->service->checkOut($a);
        $this->post(route('staff.table', $a), ['table_no' => 1])->assertSessionHasErrors('ticket');
    }

    public function test_この機能の前に入店した台が未設定の組は店舗画面で知らせて台を選べる(): void
    {
        $a = $this->enter('あ');
        $b = $this->enter('い');
        // 台の記録がなかったころに入店した組
        $a->forceFill(['table_no' => null])->save();
        $this->actingAsStaff();

        $this->get('/staff/board')->assertOk()
            ->assertSee('台が決まっていない組')
            ->assertSee('台が未設定');

        // 台2（い がいる）を選ぶと入れ替えで、い は台が未設定になる
        $this->post(route('staff.table', $a), ['table_no' => 2])
            ->assertSessionHas('status', "{$a->id}番を台2にしました。台2にいた{$b->id}番は台が未設定になりました。");
        $this->assertNull($b->fresh()->table_no);
        $this->post(route('staff.table', $b), ['table_no' => 1]);
        $this->assertSame(1, $b->fresh()->table_no);

        $this->get('/staff/board')->assertDontSee('台が決まっていない組');
    }

    public function test_スコア入力の候補とマイページに台が出る(): void
    {
        $this->enter('あ');
        $b = $this->enter('い');

        $this->actingAsStaff();
        $this->get('/staff/scores')->assertOk()->assertSeeInOrder(['台1', 'あ', '台2', 'い']);

        $this->actingAs($b->user);
        $this->get('/dashboard')->assertOk()->assertSee('あなたの台：台2');
    }

    public function test_スコア入力のボタンから退店して30分たった人は消える(): void
    {
        config(['ticket.score_candidate_after_leave_minutes' => 30]);
        $playing = $this->enter('ぷれいちゅう');
        $left = $this->enter('たいてんした');
        $this->service->checkOut($left);
        $this->actingAsStaff();

        $button = fn (Reservation $r) => 'data-player-id="'.$r->user_id.'"';

        // 退店して29分：まだ出る
        $this->travel(29)->minutes();
        $this->get('/staff/scores')->assertOk()->assertSee($button($playing), false)->assertSee($button($left), false);

        // 退店して30分：消える（プレイ中の人は出たまま）
        $this->travel(1)->minutes();
        $this->get('/staff/scores')->assertOk()->assertSee($button($playing), false)->assertDontSee($button($left), false);

        // 0分にすると、退店した人はすぐ出ない
        $this->travelBack();
        config(['ticket.score_candidate_after_leave_minutes' => 0]);
        $this->get('/staff/scores')->assertOk()->assertDontSee($button($left), false);
    }
}
