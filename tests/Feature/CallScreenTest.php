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
 * 店の外のiPadに映す、呼び出し中の番号の画面（/calls）のテスト。
 */
class CallScreenTest extends TestCase
{
    use RefreshDatabase;

    private ReservationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ticket.games' => ['darts', 'minigame']]);
        $this->service = app(ReservationService::class);
    }

    private function reserve(GameType $game, ?string $nickname = null): Reservation
    {
        $user = $nickname === null ? User::factory()->create() : User::factory()->create(['nickname' => $nickname]);

        return $this->service->create($user, $game, 2);
    }

    /** @return array<string, list<int>> ゲーム → 番号 */
    private function numbersByGame(array $json): array
    {
        $result = [];
        foreach ($json['groups'] as $group) {
            foreach ($group['lanes'] as $lane) {
                $result[$lane['game']] = $lane['numbers'];
            }
        }

        return $result;
    }

    public function test_ログインなしで開けて呼び出し中の番号だけをゲームごとに出す(): void
    {
        $darts1 = $this->reserve(GameType::Darts);
        $darts2 = $this->reserve(GameType::Darts);
        $waiting = $this->reserve(GameType::Darts);
        $billiards = $this->reserve(GameType::Billiards);
        $this->reserve(GameType::AirHockey); // 順番待ちのまま

        $this->service->callNext(GameType::Darts);
        $this->travel(1)->minutes();
        $this->service->callNext(GameType::Darts);
        $this->service->callNext(GameType::Billiards);

        $json = $this->getJson('/calls/data')->assertOk()->json();

        $this->assertSame(['darts', 'minigame'], array_column($json['groups'], 'key'));
        $this->assertSame(['ダーツ', 'ミニゲーム'], array_column($json['groups'], 'label'));
        $this->assertSame([
            'darts' => [$darts1->id, $darts2->id], // 呼び出した順
            'billiards' => [$billiards->id],
            'table_soccer' => [],
            'air_hockey' => [],
        ], $this->numbersByGame($json));
        $this->assertNotContains($waiting->id, $this->numbersByGame($json)['darts']);

        $this->get('/calls')->assertOk()
            ->assertSee('お呼び出し中の番号')
            ->assertSee('data-number="'.$darts1->id.'"', false)
            ->assertSee('data-number="'.$billiards->id.'"', false)
            ->assertDontSee('data-number="'.$waiting->id.'"', false)
            ->assertSee(route('calls.data'))
            ->assertSee('calls.webmanifest')
            ->assertSee('noindex', false)
            ->assertSee('id="cs-sound"', false)
            ->assertSee('data-interval="3"', false);
    }

    public function test_番号とゲームの種類のほかは出さずスタッフの画面へのリンクも置かない(): void
    {
        $this->reserve(GameType::Darts, 'ひみつのなまえ');
        $this->service->callNext(GameType::Darts);

        $response = $this->getJson('/calls/data')->assertOk();
        $this->assertStringNotContainsString('ひみつのなまえ', $response->getContent());
        $this->assertSame(['groups', 'updated_at'], array_keys($response->json()));
        $this->assertSame(['game', 'label', 'numbers'], array_keys($response->json('groups.0.lanes.0')));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $page = $this->get('/calls')->assertOk();
        $page->assertDontSee('ひみつのなまえ');
        $html = $page->getContent();
        $this->assertStringNotContainsString('/staff', $html);
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    public function test_到着済み_保留_入店済み_期限切れの番号は出さない(): void
    {
        $entered = $this->reserve(GameType::Darts);
        $held = $this->reserve(GameType::Darts);
        $arrived = $this->reserve(GameType::Billiards);
        $expired = $this->reserve(GameType::TableSoccer);

        // 呼び出して、QRコードで入店（台が空いているのでプレイ中になる）
        $this->service->callNext(GameType::Darts);
        $this->assertSame(ReservationStatus::Entering, $this->service->checkIn($entered->user->qr_token)->status);

        // 呼び出して、保留（順番待ちに戻る）
        $this->service->callNext(GameType::Darts);
        $this->service->hold($held->refresh());

        // 来店したが満台だった（到着済み）
        $this->service->callNext(GameType::Billiards);
        $arrived->refresh()->applyStatus(ReservationStatus::Arrived);
        $arrived->save();

        // 呼び出してから30分たった
        $this->service->callNext(GameType::TableSoccer);
        $this->travel((int) config('ticket.call_timeout_minutes'))->minutes();

        $numbers = $this->numbersByGame($this->getJson('/calls/data')->assertOk()->json());

        $this->assertSame([], array_merge(...array_values($numbers)));
        // 画面を開いただけでは、DBを書きかえない（期限切れも calling のまま。不在にするのはスタッフや参加者の操作のとき）
        $this->assertSame(ReservationStatus::Calling, $expired->refresh()->status);
    }

    public function test_出店していないゲームは出さない(): void
    {
        config(['ticket.games' => ['darts']]);

        $json = $this->getJson('/calls/data')->assertOk()->json();

        $this->assertSame(['darts'], array_column($json['groups'], 'key'));
        $this->assertSame(['darts'], array_keys($this->numbersByGame($json)));
    }

    public function test_スタッフでも参加者でも開ける(): void
    {
        $this->actingAs(User::factory()->staff()->create())->get('/calls')->assertOk();
        $this->actingAs(User::factory()->create())->get('/calls')->assertOk();
    }

    public function test_店舗画面に表示画面の場所を出す(): void
    {
        $this->actingAs(User::factory()->staff()->create())
            ->get('/staff')->assertOk()
            ->assertSee(route('calls.screen'));
    }

    public function test_データは1分に240回まで(): void
    {
        // 3秒おきの更新（1台で1分20回）なら、同じIPから12台まで並べられる
        for ($i = 0; $i < 240; $i++) {
            $this->getJson('/calls/data')->assertOk();
        }
        $this->getJson('/calls/data')->assertStatus(429);
    }
}
