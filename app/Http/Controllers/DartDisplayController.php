<?php

namespace App\Http\Controllers;

use App\Enums\DartsGame;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 電源が入らない（自動で点数を計算できない）ダーツ台の横に置く、点数の表示画面。
 *
 * 流れ：
 *   1. スタッフがスコア入力の「ダーツ盤をタップして計算」で投げを入れる（resources/js/staff-dart-pad.js）
 *   2. そのたびに、入れた投げをここ（update）に送る。サーバーはキャッシュに1つだけ覚えておく（台は1台の前提）
 *   3. 台の横の端末で開いた表示画面（show）が、数秒おきに data を取りに来て、残りの点数などを大きく出す
 *      （点数の計算は表示画面の側で、盤タップと同じ dart-count.js で行う）
 *
 * 表示画面はログインなしで開ける（署名付きURL）。
 * 台の横の端末はお客さんの手の届くところに置くので、スタッフでログインしたまま置くと、
 * アドレスバーからスタッフの画面（呼び出し・入店など）を開けてしまう。呼び出し番号の画面（/calls）と同じ考え方。
 * そのかわり、URLにはスタッフ画面からしか分からない署名を付け、出すのはニックネームと投げ・点数だけにする。
 * DBは書きかえない（記録は今までどおりスコア入力の「記録する」で保存する）。
 */
class DartDisplayController extends Controller
{
    /** 表示画面がデータを取りに来る間隔（秒） */
    public const REFRESH_SECONDS = 2;

    /** キャッシュに覚えておく時間。入れっぱなしで忘れても、そのうち消える */
    private const TTL_MINUTES = 180;

    private const CACHE_KEY = 'dart-display:state';

    /** 1人あたりの投げの上限（301で1本も当たらなくても十分な数） */
    private const MAX_THROWS = 150;

    /** 一度に表示する人数の上限（スコア入力でまとめて記録できる人数と同じ） */
    private const MAX_PLAYERS = 8;

    /**
     * スタッフのスコア入力画面に出す、表示画面のURL（署名付き・期限なし）。
     * 本番はリバースプロキシ（Caddy）の後ろで http / https が入れかわることがあるので、
     * 署名はパスとクエリだけで作る（signed:relative で確かめる）。QRコード用にだけ、頭にサイトのURLを付ける。
     */
    public static function url(): string
    {
        return url(URL::signedRoute('darts.display', [], null, false));
    }

    public function show(): View
    {
        return view('darts-display', [
            'dataUrl' => URL::signedRoute('darts.display.data', [], null, false),
            'interval' => self::REFRESH_SECONDS,
        ]);
    }

    /** 表示画面が数秒おきに取りに来る、いまの投げ（JSON） */
    public function data(): JsonResponse
    {
        return response()->json(Cache::get(self::CACHE_KEY) ?? self::emptyState())
            ->header('Cache-Control', 'no-store');
    }

    /**
     * スタッフの盤タップから、いまの投げを受け取って覚える（スタッフ専用）。
     * players を空で送ると、表示を消す（「記録する」を押したとき）。
     */
    public function update(Request $request): JsonResponse
    {
        $starts = array_map(fn (DartsGame $game) => $game->startPoints(), DartsGame::available());

        $data = $request->validate([
            'start' => ['required', 'integer', Rule::in($starts)],
            'players' => ['present', 'array', 'max:'.self::MAX_PLAYERS],
            'players.*' => ['array:id,throws'],
            'players.*.id' => ['required', 'integer', 'distinct'],
            'players.*.throws' => ['present', 'array', 'max:'.self::MAX_THROWS],
            'players.*.throws.*' => ['array:mult,num'],
            'players.*.throws.*.mult' => ['required', 'integer', 'between:1,3'],
            'players.*.throws.*.num' => ['required', 'integer', Rule::in([0, ...range(1, 20), 25, 50])],
            'current' => ['nullable', 'integer'],
        ]);

        $rows = $data['players'];

        // ブル（25・50）とミス（0）は、ダブル・トリプルにならない
        foreach ($rows as $i => $row) {
            foreach ($row['throws'] as $j => $t) {
                if (in_array((int) $t['num'], [0, 25, 50], true) && (int) $t['mult'] !== 1) {
                    return response()->json(['message' => '投げの形が正しくありません。', 'errors' => ["players.$i.throws.$j" => ['invalid']]], 422);
                }
            }
        }

        // ニックネームは送られてきた文字ではなく、DBから引く（参加者のアカウントだけ）
        $ids = array_map(fn ($row) => (int) $row['id'], $rows);
        $nicknames = $ids === [] ? collect() : User::query()
            ->where('role', UserRole::Guest)
            ->whereKey($ids)
            ->pluck('nickname', 'id');

        $players = [];
        $current = null;
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            if (! $nicknames->has($id)) {
                continue;
            }
            if (isset($data['current']) && (int) $data['current'] === $id) {
                $current = count($players);
            }
            $players[] = [
                'nickname' => $nicknames[$id],
                'throws' => array_map(fn ($t) => ['mult' => (int) $t['mult'], 'num' => (int) $t['num']], $row['throws']),
            ];
        }

        $state = [
            'start' => (int) $data['start'],
            'players' => $players,
            'current' => $current,
            'updated_at' => now()->format('H:i:s'),
        ];

        if ($players === []) {
            Cache::forget(self::CACHE_KEY);
        } else {
            Cache::put(self::CACHE_KEY, $state, now()->addMinutes(self::TTL_MINUTES));
        }

        return response()->json(['ok' => true]);
    }

    /** @return array{start: int, players: list<array{nickname: string, throws: list<array{mult: int, num: int}>}>, current: ?int, updated_at: string} */
    private static function emptyState(): array
    {
        return [
            'start' => DartsGame::available()[0]->startPoints(),
            'players' => [],
            'current' => null,
            'updated_at' => now()->format('H:i:s'),
        ];
    }
}
