<?php

namespace Tests\Feature;

use App\Enums\DartsGame;
use App\Models\DartScore;
use App\Models\User;
use App\Services\RankingPrize;
use App\Services\RankingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * マイページの「ランキングの景品」の案内（締め切り・受け取り時間・景品の対象か）のテスト。
 */
class RankingPrizeTest extends TestCase
{
    use RefreshDatabase;

    private function score(User $user, int $darts): void
    {
        $score = new DartScore(['game' => DartsGame::Game301, 'darts_thrown' => $darts, 'remaining_points' => 0]);
        $score->user()->associate($user);
        $score->save();
    }

    /**
     * 5人の記録。PPDの高い順に 1位〜5位（$users[0] が1位）。
     *
     * @return list<User>
     */
    private function fivePlayers(): array
    {
        // ランキングは日ごとなので、学園祭1日目の朝に記録する
        $this->travelTo('2026-12-18 11:00:00');
        $users = User::factory()->count(5)->create()->all();
        foreach ([15, 18, 21, 24, 27] as $i => $darts) {
            $this->score($users[$i], $darts);
        }

        return $users;
    }

    public function test_時刻で案内の段階が変わる(): void
    {
        $prize = app(RankingPrize::class);

        $this->travelTo('2026-12-18 15:29:59');
        $this->assertSame(RankingPrize::BEFORE_CLOSE, $prize->notice(1)['phase']);

        $this->travelTo('2026-12-18 15:30:00');
        $this->assertSame(RankingPrize::PICKUP, $prize->notice(1)['phase']);

        $this->travelTo('2026-12-18 15:59:59');
        $this->assertSame(RankingPrize::PICKUP, $prize->notice(1)['phase']);

        $this->travelTo('2026-12-18 16:00:00');
        $this->assertSame(RankingPrize::ENDED, $prize->notice(1)['phase']);

        // 2日目も同じ時刻で判定する
        $this->travelTo('2026-12-19 10:00:00');
        $this->assertSame(RankingPrize::BEFORE_CLOSE, $prize->notice(1)['phase']);
    }

    public function test_ut_cで渡されても日本時間で判定する(): void
    {
        // 06:45 UTC = 15:45 日本時間
        $notice = app(RankingPrize::class)->notice(2, now()->setTimezone('UTC')->setDate(2026, 12, 18)->setTime(6, 45));
        $this->assertSame(RankingPrize::PICKUP, $notice['phase']);
    }

    public function test_景品の対象は設定の順位まで(): void
    {
        $prize = app(RankingPrize::class);

        $this->assertTrue($prize->notice(1)['winner']);
        $this->assertTrue($prize->notice(3)['winner']);
        $this->assertFalse($prize->notice(4)['winner']);
        $this->assertFalse($prize->notice(null)['winner']);

        config(['ticket.ranking_prize.ranks' => 5]);
        $this->assertTrue($prize->notice(5)['winner']);

        config(['ticket.ranking_prize.ranks' => 0]);
        $this->assertNull($prize->notice(1));
    }

    public function test_締め切りと受け取りの時刻は設定で変えられる(): void
    {
        config(['ticket.ranking_prize' => ['ranks' => 3, 'close_at' => '15:00', 'pickup_start' => '15:15', 'pickup_end' => '15:45']]);
        $prize = app(RankingPrize::class);

        $this->travelTo('2026-12-18 15:10:00');
        $this->assertSame(RankingPrize::CLOSED, $prize->notice(1)['phase']);

        $this->travelTo('2026-12-18 15:15:00');
        $this->assertSame(RankingPrize::PICKUP, $prize->notice(1)['phase']);

        // 書き間違いの時刻は、既定の時刻にする（画面を壊さない）
        config(['ticket.ranking_prize.close_at' => '25:99']);
        $this->assertSame('15:30', $prize->notice(1)['close_at']);

        config(['ticket.ranking_prize.close_at' => '9:30']);
        $this->assertSame('09:30', $prize->notice(1)['close_at']);
    }

    public function test_締め切り前はマイページに締め切りと受け取り時間を出す(): void
    {
        $users = $this->fivePlayers();
        $this->travelTo('2026-12-18 13:00:00');

        // 4位の人には、案内だけ
        $this->actingAs($users[3]);
        $this->get('/dashboard')->assertOk()
            ->assertSee('ランキングは本日')
            ->assertSee('15:30')
            ->assertSee('1〜3位の人には景品があるよ')
            ->assertSee('15:30〜16:00')
            ->assertDontSee('いま景品圏内');

        // 3位の人には、景品圏内と出す
        $this->actingAs($users[2]);
        $this->get('/dashboard')->assertOk()
            ->assertSee('いま景品圏内')
            ->assertSee('15:30〜16:00');
    }

    public function test_記録がない人にも案内を出す(): void
    {
        $this->travelTo('2026-12-18 13:00:00');
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')->assertOk()
            ->assertSee('まだ記録がありません')
            ->assertSee('1〜3位の人には景品があるよ');
    }

    public function test_受け取り時間は3位以内の人に景品の対象と出す(): void
    {
        $users = $this->fivePlayers();
        $this->travelTo('2026-12-18 15:40:00');

        $this->actingAs($users[0]);
        $this->get('/dashboard')->assertOk()
            ->assertSee('景品の対象です')
            ->assertSee('15:30〜16:00')
            ->assertSee('このマイページをスタッフに見せてね');

        $this->actingAs($users[4]);
        $this->get('/dashboard')->assertOk()
            ->assertDontSee('景品の対象です')
            ->assertSee('本日のランキングは15:30で締め切りました');
    }

    public function test_受け取り時間が終わったら終了と出す(): void
    {
        $users = $this->fivePlayers();
        $this->travelTo('2026-12-18 16:05:00');

        $this->actingAs($users[0]);
        $this->get('/dashboard')->assertOk()
            ->assertSee('受け取りは、16:00で終了しました')
            ->assertDontSee('景品の対象です');
    }

    public function test_景品なしの設定では案内を出さない(): void
    {
        config(['ticket.ranking_prize.ranks' => 0]);
        $users = $this->fivePlayers();
        $this->travelTo('2026-12-18 15:40:00');

        $this->actingAs($users[0]);
        $this->get('/dashboard')->assertOk()
            ->assertSee('ダーツの順位')
            ->assertDontSee('景品');
    }

    public function test_ダーツを出店しないときは記録のない人に案内を出さない(): void
    {
        config(['ticket.games' => ['minigame']]);
        $this->travelTo('2026-12-18 13:00:00');
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')->assertOk()->assertDontSee('景品');
    }

    public function test_ランキングは日ごとに集計する(): void
    {
        $service = app(RankingService::class);
        [$a, $b] = User::factory()->count(2)->create()->all();

        // 1日目：Aが1位
        $this->travelTo('2026-12-18 11:00:00');
        $this->score($a, 15); // 20.07
        $this->score($b, 21); // 14.33

        // 2日目：Bだけが記録（Aの1日目の記録は数えない）
        $this->travelTo('2026-12-19 00:00:00');
        $this->assertTrue($service->all()->isEmpty());
        $this->assertNull($service->standingOf($a));

        $this->travelTo('2026-12-19 10:30:00');
        $this->score($b, 27); // 11.15

        $today = $service->all();
        $this->assertSame([$b->id], $today->map(fn ($e) => $e['user']->id)->all());
        $this->assertSame(1, $today[0]['plays']);
        $this->assertSame(1, $service->standingOf($b)['entry']['rank']);

        // 日を指定すれば、前の日のランキングも見られる
        $first = $service->all(CarbonImmutable::parse('2026-12-18'));
        $this->assertSame([$a->id, $b->id], $first->map(fn ($e) => $e['user']->id)->all());

        $this->assertSame(['2026-12-18', '2026-12-19'], array_map(fn ($d) => $d->format('Y-m-d'), $service->recordedDays()));

        // 日ごとにしない設定なら、2日間の通算
        config(['ticket.ranking_daily' => false]);
        $this->assertSame([$a->id, $b->id], $service->all()->map(fn ($e) => $e['user']->id)->all());
        $this->assertSame(2, $service->entryOf($b)['plays']);
    }

    public function test_2日目のマイページは2日目の順位で景品の対象を決める(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->travelTo('2026-12-18 11:00:00');
        $this->score($a, 15);

        $this->travelTo('2026-12-19 15:40:00');
        $this->score($b, 27);

        // 1日目の1位でも、2日目に記録がなければ対象にならない
        $this->actingAs($a);
        $this->get('/dashboard')->assertOk()
            ->assertSee('今日（12/19）の記録だけ')
            ->assertSee('今日はまだ記録がありません')
            ->assertDontSee('景品の対象です');

        $this->actingAs($b);
        $this->get('/dashboard')->assertOk()->assertSee('景品の対象です');
    }

    public function test_スタッフのランキングで日を切り替えられる(): void
    {
        $a = User::factory()->create(['nickname' => 'あさ']);
        $b = User::factory()->create(['nickname' => 'ひる']);
        $this->travelTo('2026-12-18 11:00:00');
        $this->score($a, 15);
        $this->travelTo('2026-12-19 11:00:00');
        $this->score($b, 21);

        $this->actingAs(User::factory()->staff()->create(['nickname' => 'staff01']));

        $this->get('/staff/ranking')->assertOk()
            ->assertSee('12/19（今日）')
            ->assertSee('ひる')
            ->assertDontSee('あさ');

        $this->get('/staff/ranking?day=2026-12-18')->assertOk()
            ->assertSee('あさ')
            ->assertDontSee('ひる');

        $this->get('/staff/ranking?day=bad')->assertSessionHasErrors('day');

        $csv = $this->get('/staff/summary/ranking.csv?day=2026-12-18')->assertOk()->streamedContent();
        $this->assertStringContainsString('あさ', $csv);
        $this->assertStringNotContainsString('ひる', $csv);
    }
}
