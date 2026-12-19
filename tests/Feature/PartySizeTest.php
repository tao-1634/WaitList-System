<?php

namespace Tests\Feature;

use App\Enums\GameType;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 券の人数より少なく来たときに、店舗画面で人数を減らすテスト（「人数を1人減らす」ボタン）。
 */
class PartySizeTest extends TestCase
{
    use RefreshDatabase;

    private ReservationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ReservationService::class);
        config(['ticket.entry_fee_per_person.darts' => 100, 'ticket.extension_fee_per_person.darts' => 100]);
    }

    private function ticket(int $partySize, string $nickname = 'だいひょう'): Reservation
    {
        return $this->service->create(User::factory()->create(['nickname' => $nickname]), GameType::Darts, $partySize);
    }

    private function actingAsStaff(): void
    {
        $this->actingAs(User::factory()->staff()->create());
    }

    public function test_2名の券で1人だけ来たら入店後でも1名に減らせて料金も1名分になる(): void
    {
        $reservation = $this->ticket(2);
        $this->service->callNext(GameType::Darts);
        // スキャンで、そのまま入店になる（料金は券の人数＝2名分で記録される）
        $this->service->checkIn($reservation->user->qr_token);
        $this->assertSame(200, $reservation->fresh()->entry_fee);

        $this->actingAsStaff();
        $url = route('staff.reduce', $reservation);

        // 店舗画面のプレイ中のカードに「ほか 1名（同行者登録なし）」と「人数を1人減らす」が出る
        $this->get('/staff/board')->assertOk()
            ->assertSeeInOrder(['だいひょう様', 'ほか', '1名', '同行者登録なし', '人数を1人減らす'])
            ->assertSee($url, false);

        $this->post($url)->assertRedirect(route('staff.index'))
            ->assertSessionHas('status', "{$reservation->id}番の人数を1名にしました。料金は 100円（1名分）です。");

        $fresh = $reservation->fresh();
        $this->assertSame(1, $fresh->party_size);
        $this->assertSame(100, $fresh->entry_fee);
        $this->assertSame(ReservationStatus::Entering, $fresh->status);
        // 延長料金の見積もりも1名分になる
        $this->assertSame(100, $fresh->extensionFeeQuote());

        // 1名になったら、もう行もボタンも出ない
        $this->get('/staff/board')->assertDontSee('同行者登録なし')->assertDontSee($url, false);
    }

    public function test_呼び出し中に減らすと入店のときに減らした人数分の料金になる(): void
    {
        $reservation = $this->ticket(3);
        $this->service->callNext(GameType::Darts);

        // 呼び出し中に、2名に減らす（まだ入店していないので料金は記録されていない）
        $this->service->reduceParty($reservation);
        $fresh = $reservation->fresh();
        $this->assertSame(2, $fresh->party_size);
        $this->assertNull($fresh->entry_fee);

        // 照合すると、減らした人数で料金が記録される
        $this->service->checkIn($reservation->user->qr_token);
        $this->assertSame(200, $reservation->fresh()->entry_fee);
    }

    public function test_登録済みの同行者がいる分までは減らせない(): void
    {
        $reservation = $this->ticket(3);
        $this->service->join(User::factory()->create(['nickname' => 'どうこう']), $reservation);
        $this->service->callNext(GameType::Darts);

        $this->actingAsStaff();
        // 3名のうち、代表者＋同行者1人が登録済み。未登録は1名だけなので、1回だけ減らせる
        $this->post(route('staff.reduce', $reservation))->assertSessionHasNoErrors();
        $this->assertSame(2, $reservation->fresh()->party_size);

        $this->post(route('staff.reduce', $reservation))
            ->assertSessionHasErrors(['ticket' => 'これ以上は減らせません。登録済みの方が来ていないときは、その方の「退店」を押してください。']);
        $this->assertSame(2, $reservation->fresh()->party_size);
    }

    public function test_1名の組と延長したあとと終わった整理券は減らせない(): void
    {
        $this->actingAsStaff();

        $single = $this->ticket(1, 'ひとり');
        $this->service->callNext(GameType::Darts);
        $this->post(route('staff.reduce', $single))
            ->assertSessionHasErrors(['ticket' => 'これ以上は減らせません（1名の組です）。']);

        $extended = $this->ticket(2, 'えんちょう');
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($extended->user->qr_token);
        $this->service->extend($extended);

        // 延長済みの組には、未登録の人数は出るが、ボタンは出ない
        $this->get('/staff/board')->assertSee('同行者登録なし')->assertDontSee(route('staff.reduce', $extended), false);
        $this->post(route('staff.reduce', $extended))
            ->assertSessionHasErrors(['ticket' => '延長したあとは、人数を減らせません。']);
        $this->assertSame(2, $extended->fresh()->party_size);

        $this->service->checkOut($extended);
        $this->post(route('staff.reduce', $extended))->assertSessionHasErrors(['ticket' => '終わった整理券です。']);
    }

    public function test_順番待ちのあいだは減らせずボタンも出ない(): void
    {
        $reservation = $this->ticket(2);
        $this->actingAsStaff();

        $this->get('/staff/board')->assertOk()->assertDontSee(route('staff.reduce', $reservation), false);
        $this->post(route('staff.reduce', $reservation))
            ->assertSessionHasErrors(['ticket' => '呼び出されるまでは、人数を減らせません。']);
        $this->assertSame(2, $reservation->fresh()->party_size);
    }

    public function test_到着済みで台を待っているあいだは減らせる(): void
    {
        // 2組を呼び出したあと、先の組が入店して満台になる
        config(['ticket.tables.darts' => 2]);
        $playing = $this->ticket(1, 'さきのひと');
        $reservation = $this->ticket(2);
        $this->service->callNext(GameType::Darts);
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($playing->user->qr_token);
        config(['ticket.tables.darts' => 1]);
        $this->service->checkIn($reservation->user->qr_token); // 満台なので到着済みになる
        $this->assertSame(ReservationStatus::Arrived, $reservation->fresh()->status);

        $this->actingAsStaff();
        $this->get('/staff/board')->assertSee(route('staff.reduce', $reservation), false);
        $this->post(route('staff.reduce', $reservation))->assertSessionHasNoErrors();
        $this->assertSame(1, $reservation->fresh()->party_size);
    }

    public function test_入店から5分を過ぎたら減らせずボタンも出ない(): void
    {
        $this->freezeTime();
        $reservation = $this->ticket(3);
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($reservation->user->qr_token);
        $url = route('staff.reduce', $reservation);
        $this->actingAsStaff();

        // 入店から4分59秒：まだ押せる。ボタンの下に期限（入店＋5分）が出る
        $this->travel(299)->seconds();
        $this->get('/staff/board')->assertSee($url, false)
            ->assertSee(now()->subSeconds(299)->addMinutes(5)->format('H:i').'まで');
        $this->post($url)->assertSessionHasNoErrors();
        $this->assertSame(2, $reservation->fresh()->party_size);
        $this->assertSame(200, $reservation->fresh()->entry_fee);

        // ちょうど5分：もう押せない（画面にボタンが残っていても、サーバーで断る）
        $this->travel(1)->seconds();
        $this->get('/staff/board')->assertSee('同行者登録なし')->assertDontSee($url, false);
        $this->post($url)->assertSessionHasErrors(['ticket' => '入店から5分を過ぎたため、人数を減らせません。']);
        $this->assertSame(2, $reservation->fresh()->party_size);
        $this->assertSame(200, $reservation->fresh()->entry_fee);
    }

    // ---- 組の全員が登録しないと入店できない（ticket.require_companions） ----

    public function test_全員が登録するまでは照合しても入店できない(): void
    {
        config(['ticket.require_companions' => true]);
        $reservation = $this->ticket(3);
        $this->service->join(User::factory()->create(['nickname' => 'どうこう']), $reservation);
        $this->service->callNext(GameType::Darts);

        // 代表者のマイページに、足りない人数が出る
        $this->actingAs($reservation->user)->get('/dashboard')->assertOk()
            ->assertSee('あと1名の登録が必要です。組の全員が登録するまで、入店できません。');

        // 店舗画面にも出る
        $this->actingAsStaff();
        $this->get('/staff/board')->assertOk()->assertSee('全員が登録するまで入店できません');

        // 照合しても入店にならない（呼び出し中のまま）
        $this->postJson('/staff/checkin', ['code' => $reservation->user->qr_token])
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'message' => '同行者の登録が済んでいません（3名のうち2名が登録済み）。同じ組の方に、代表者のスマホの同行者用QRコードを読み取ってもらってください。来ていない方の分は、店舗画面の「人数を1人減らす」を押してください。']);
        $this->assertSame(ReservationStatus::Calling, $reservation->fresh()->status);

        // 来ていない1人の分を減らすと、入店できる。料金は2名分
        $this->post(route('staff.reduce', $reservation))->assertSessionHasNoErrors();
        $this->postJson('/staff/checkin', ['code' => $reservation->user->qr_token])->assertOk()->assertJson(['result' => 'entered']);
        $fresh = $reservation->fresh();
        $this->assertSame(ReservationStatus::Entering, $fresh->status);
        $this->assertSame(200, $fresh->entry_fee);
    }

    public function test_到着済みのあとで同行者が外れたら入店させるも断る(): void
    {
        config(['ticket.require_companions' => true, 'ticket.tables.darts' => 2]);
        $playing = $this->ticket(1, 'さきのひと');
        $reservation = $this->ticket(2);
        $this->service->join($companion = User::factory()->create(['nickname' => 'どうこう']), $reservation);
        $this->service->callNext(GameType::Darts);
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($playing->user->qr_token);
        config(['ticket.tables.darts' => 1]);
        $this->service->checkIn($reservation->user->qr_token); // 全員登録済み。満台なので到着済み
        $this->assertSame(ReservationStatus::Arrived, $reservation->fresh()->status);

        // 代表者が同行者を外した（到着済みのあいだは外せる）
        $this->service->removeCompanion($reservation->user, $companion);
        $this->service->checkOut($playing);

        $this->actingAsStaff();
        $this->post(route('staff.enter', $reservation))->assertSessionHasErrors('ticket');
        $this->assertSame(ReservationStatus::Arrived, $reservation->fresh()->status);

        $this->post(route('staff.reduce', $reservation))->assertSessionHasNoErrors();
        $this->post(route('staff.enter', $reservation))->assertSessionHasNoErrors();
        $this->assertSame(100, $reservation->fresh()->entry_fee);
    }

    public function test_設定を切ると登録なしでも入店できる(): void
    {
        config(['ticket.require_companions' => false]);
        $reservation = $this->ticket(3);
        $this->service->callNext(GameType::Darts);

        $this->service->checkIn($reservation->user->qr_token);
        $this->assertSame(ReservationStatus::Entering, $reservation->fresh()->status);

        $this->actingAs($reservation->user)->get('/dashboard')->assertDontSee('登録が必要です');
    }

    public function test_スタッフ以外は人数を減らせない(): void
    {
        $reservation = $this->ticket(2);

        $this->actingAs($reservation->user)->post(route('staff.reduce', $reservation))->assertForbidden();
        $this->assertSame(2, $reservation->fresh()->party_size);
    }
}
