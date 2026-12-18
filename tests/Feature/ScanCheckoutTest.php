<?php

namespace Tests\Feature;

use App\Enums\GameType;
use App\Enums\ReservationStatus;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 照合の画面で、プレイ中のお客様の会員証QRを読んで「退店にする」を押す。
 */
class ScanCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private ReservationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ReservationService::class);
        $this->actingAs(User::factory()->staff()->create());
    }

    public function test_プレイ中のお客様のQRを読むと退店にするボタンの中身が返り押すと退店になる(): void
    {
        config(['ticket.tables.darts' => 2]);
        $guest = User::factory()->create();
        $ticket = $this->service->create($guest, GameType::Darts, 1);
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($guest->qr_token);
        $this->travel(5)->minutes();

        $response = $this->postJson('/staff/checkin', ['code' => $guest->qr_token])
            ->assertStatus(422)
            ->assertJson([
                'ok' => false,
                'message' => 'すでに入店しています。',
                'checkout' => ['id' => $ticket->id, 'url' => route('staff.scan.checkout', $ticket)],
            ]);
        $this->assertStringContainsString('台1', $response->json('checkout.label'));

        // 整理番号の手入力でも出る
        $this->postJson('/staff/checkin', ['code' => (string) $ticket->id])
            ->assertStatus(422)->assertJsonPath('checkout.id', $ticket->id);

        $this->postJson(route('staff.scan.checkout', $ticket))
            ->assertOk()
            ->assertJson(['ok' => true, 'result' => 'checked_out']);
        $this->assertSame(ReservationStatus::Leaving, $ticket->fresh()->status);
        $this->assertNotNull($ticket->fresh()->checked_out_at);

        // もう一度押しても（2台の端末で同時に押したなど）、エラーで返るだけ
        $this->postJson(route('staff.scan.checkout', $ticket))
            ->assertStatus(422)->assertJson(['ok' => false, 'message' => 'プレイ中のお客様ではありません。']);

        // 退店したあとに読んでも、ボタンは出ない
        $this->postJson('/staff/checkin', ['code' => $guest->qr_token])
            ->assertStatus(422)->assertJson(['message' => '退店済みの整理券です。', 'checkout' => null]);
    }

    public function test_同行者のQRでも組の整理券を退店にできる(): void
    {
        config(['ticket.tables.darts' => 1]);
        $ticket = $this->service->create(User::factory()->create(), GameType::Darts, 2);
        $this->service->join($companion = User::factory()->create(), $ticket);
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($companion->qr_token);
        $this->travel(5)->minutes();

        $this->postJson('/staff/checkin', ['code' => $companion->qr_token])
            ->assertStatus(422)->assertJsonPath('checkout.id', $ticket->id);
    }

    public function test_ほかのゲームに入店しようとして止まったときも先にプレイ中のゲームを退店にできる(): void
    {
        $guest = User::factory()->create();
        $darts = $this->service->create($guest, GameType::Darts, 1);
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($guest->qr_token);
        $this->travel(5)->minutes();

        $mini = $this->service->create($guest, GameType::Billiards, 1);
        $this->service->callNext(GameType::Billiards);

        $this->postJson('/staff/checkin', ['code' => $guest->qr_token])
            ->assertStatus(422)->assertJsonPath('checkout.id', $darts->id);

        $this->postJson(route('staff.scan.checkout', $darts))->assertOk();

        // 退店したら、そのまま読み直せばミニゲームに入店できる
        $this->postJson('/staff/checkin', ['code' => $guest->qr_token])
            ->assertOk()->assertJson(['result' => 'entered']);
        $this->assertSame(ReservationStatus::Entering, $mini->fresh()->status);
    }

    public function test_入店から5分たつまでは照合の画面から退店にできない(): void
    {
        $guest = User::factory()->create();
        $ticket = $this->service->create($guest, GameType::Darts, 1);
        $this->service->callNext(GameType::Darts);
        $this->travelTo(now()->setTime(12, 0));
        $this->service->checkIn($guest->qr_token);

        // 4分59秒：ボタンは出さず、理由を出す
        $this->travel(299)->seconds();
        $this->postJson('/staff/checkin', ['code' => $guest->qr_token])
            ->assertStatus(422)
            ->assertJsonPath('checkout.id', $ticket->id)
            ->assertJsonPath('checkout.url', null)
            ->assertJsonPath('checkout.note', '入店したばかりです（12:00 入店）。ここからの退店は、入店して5分たってから（12:05から）押せます。すぐに退店にするときは、店舗画面の「退店」を押してください。');

        // 古い画面などから直接送られてきても、退店にしない
        $this->postJson(route('staff.scan.checkout', $ticket))->assertStatus(422)->assertJson(['ok' => false]);
        $this->assertSame(ReservationStatus::Entering, $ticket->fresh()->status);

        // 店舗画面の「退店」は、いつでも押せる（ここでは押さずに、5分たつのを待つ）
        // 5分：ボタンが出て、押せる
        $this->travel(1)->seconds();
        $this->postJson('/staff/checkin', ['code' => $guest->qr_token])
            ->assertStatus(422)->assertJsonPath('checkout.url', route('staff.scan.checkout', $ticket));
        $this->postJson(route('staff.scan.checkout', $ticket))->assertOk();
    }

    public function test_店舗画面の退店は入店直後でも押せる(): void
    {
        $guest = User::factory()->create();
        $ticket = $this->service->create($guest, GameType::Darts, 1);
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($guest->qr_token);

        $this->post("/staff/reservations/{$ticket->id}/checkout")->assertRedirect();
        $this->assertSame(ReservationStatus::Leaving, $ticket->fresh()->status);
    }

    public function test_5分の制限は設定で0にすると外せる(): void
    {
        config(['ticket.scan_checkout_after_minutes' => 0]);
        $guest = User::factory()->create();
        $ticket = $this->service->create($guest, GameType::Darts, 1);
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($guest->qr_token);

        $this->postJson('/staff/checkin', ['code' => $guest->qr_token])
            ->assertStatus(422)->assertJsonPath('checkout.url', route('staff.scan.checkout', $ticket));
        $this->postJson(route('staff.scan.checkout', $ticket))->assertOk();
    }

    public function test_プレイ中でなければボタンは出ない(): void
    {
        $guest = User::factory()->create();
        $this->service->create($guest, GameType::Darts, 1);

        $this->postJson('/staff/checkin', ['code' => $guest->qr_token])
            ->assertStatus(422)->assertJson(['message' => 'まだ呼び出されていません。', 'checkout' => null]);
    }

    public function test_お客様は照合の画面から退店にできない(): void
    {
        $guest = User::factory()->create();
        $ticket = $this->service->create($guest, GameType::Darts, 1);
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($guest->qr_token);

        $this->actingAs($guest)->postJson(route('staff.scan.checkout', $ticket))->assertForbidden();
        $this->assertSame(ReservationStatus::Entering, $ticket->fresh()->status);
    }
}
