<?php

namespace Tests\Feature;

use App\Http\Controllers\DartDisplayController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 電源が入らないダーツ台の横に置く、点数の表示画面（/darts/display）のテスト。
 */
class DartDisplayTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        return User::factory()->staff()->create(['nickname' => 'staff01']);
    }

    /** スタッフ画面に出すURL（署名付き）から、パスとクエリだけを取り出す */
    private function displayPath(): string
    {
        $url = parse_url(DartDisplayController::url());

        return $url['path'].'?'.$url['query'];
    }

    private function dataPath(): string
    {
        $html = $this->get($this->displayPath())->assertOk()->getContent();
        $this->assertSame(1, preg_match('/data-url="([^"]+)"/', $html, $m));

        return html_entity_decode($m[1]);
    }

    public function test_署名付きURLならログインなしで開けて署名がないと開けない(): void
    {
        $this->get($this->displayPath())->assertOk()->assertSee('DARTS SCORE');
        $this->getJson($this->dataPath())->assertOk()->assertJson(['players' => [], 'current' => null]);

        $this->get('/darts/display')->assertForbidden();
        $this->get('/darts/display/data')->assertForbidden();
        $this->get($this->displayPath().'x')->assertForbidden();
    }

    public function test_スタッフが送った投げが表示のデータに出て記録すると消える(): void
    {
        $a = User::factory()->create(['nickname' => 'たろう']);
        $b = User::factory()->create(['nickname' => 'はなこ']);
        $staff = $this->staff();

        $this->actingAs($staff)->postJson('/staff/scores/display', [
            'start' => 301,
            'players' => [
                ['id' => $a->id, 'throws' => [['mult' => 3, 'num' => 20], ['mult' => 1, 'num' => 50], ['mult' => 1, 'num' => 0]]],
                ['id' => $b->id, 'throws' => []],
            ],
            'current' => $b->id,
        ])->assertOk();

        auth()->logout();
        $json = $this->getJson($this->dataPath())->assertOk()->json();
        $this->assertSame(301, $json['start']);
        $this->assertSame(1, $json['current']);
        $this->assertSame(['たろう', 'はなこ'], array_column($json['players'], 'nickname'));
        $this->assertSame([['mult' => 3, 'num' => 20], ['mult' => 1, 'num' => 50], ['mult' => 1, 'num' => 0]], $json['players'][0]['throws']);
        // ユーザーのIDは表示画面に出さない
        $this->assertArrayNotHasKey('id', $json['players'][0]);

        $this->actingAs($staff)->postJson('/staff/scores/display', ['start' => 301, 'players' => [], 'current' => null])->assertOk();
        auth()->logout();
        $this->getJson($this->dataPath())->assertOk()->assertJson(['players' => []]);
    }

    public function test_送れるのはスタッフだけで形が正しくない投げは受け付けない(): void
    {
        $guest = User::factory()->create();
        $payload = ['start' => 301, 'players' => [['id' => $guest->id, 'throws' => []]], 'current' => null];

        $this->postJson('/staff/scores/display', $payload)->assertUnauthorized();
        $this->actingAs($guest)->postJson('/staff/scores/display', $payload)->assertForbidden();

        $staff = $this->staff();
        $bad = fn (array $throw) => ['start' => 301, 'players' => [['id' => $guest->id, 'throws' => [$throw]]], 'current' => null];
        $this->actingAs($staff)->postJson('/staff/scores/display', $bad(['mult' => 2, 'num' => 50]))->assertUnprocessable();
        $this->actingAs($staff)->postJson('/staff/scores/display', $bad(['mult' => 4, 'num' => 20]))->assertUnprocessable();
        $this->actingAs($staff)->postJson('/staff/scores/display', $bad(['mult' => 1, 'num' => 21]))->assertUnprocessable();
        $this->actingAs($staff)->postJson('/staff/scores/display', $bad(['mult' => 1, 'num' => 20, 'x' => 1]))->assertUnprocessable();
        $this->actingAs($staff)->postJson('/staff/scores/display', ['start' => 999, 'players' => []])->assertUnprocessable();

        // スタッフのアカウントは、ニックネームを表示に出さない（参加者だけ）
        $this->actingAs($staff)->postJson('/staff/scores/display', [
            'start' => 301, 'players' => [['id' => $staff->id, 'throws' => []]], 'current' => $staff->id,
        ])->assertOk();
        auth()->logout();
        $this->getJson($this->dataPath())->assertOk()->assertJson(['players' => [], 'current' => null]);
    }

    public function test_スコア入力画面に表示画面のURLとQRコードが出る(): void
    {
        $this->actingAs($this->staff())->get('/staff/scores')
            ->assertOk()
            ->assertSee('お客さん向けの点数表示')
            ->assertSee('/darts/display?signature=', false);
    }
}
