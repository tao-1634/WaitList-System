<?php

namespace App\Http\Controllers;

use App\Enums\GameType;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

/**
 * 店の外に置くiPadに映す、「いま呼び出し中の番号」だけの画面（ログイン不要・閲覧専用）。
 *
 * ログインなしで開けるようにしているのは、セキュリティのため。
 * 外に置いた端末は、通りがかった人にも触られる。スタッフでログインした端末を置くと、
 * アドレスバーからスタッフの画面（呼び出し・入店・退店など）を開けてしまう。
 * ログインなしの画面にしておけば、端末にスタッフの権限が残らない。
 *
 * そのかわり、誰でも見られる前提で、出すのは「ゲームの種類」と「整理券の番号」だけにする。
 * ニックネーム・人数・時刻など、ほかの情報は出さない（JSONにも入れない）。
 *
 * この画面はデータを読むだけで、DBを書きかえない。
 * 呼び出しの期限（30分）を過ぎた整理券は、ReservationService::expireOverdueCalls() で不在にするまで
 * calling のまま残ることがあるので、ここでは期限で絞って、出さないようにする。
 */
class CallScreenController extends Controller
{
    /** 画面を更新する間隔（秒）。呼んだらすぐ外の画面に出るように短くしている（1回の中身は小さい） */
    public const REFRESH_SECONDS = 3;

    public function show(): View
    {
        return view('calls-screen', [
            'data' => $this->payload(),
            'interval' => self::REFRESH_SECONDS,
        ]);
    }

    /** 画面が数秒おきに取りに来る、いま呼び出し中の番号（JSON） */
    public function data(): JsonResponse
    {
        return response()->json($this->payload())
            ->header('Cache-Control', 'no-store');
    }

    /**
     * 画面に出す中身。出店中のゲームを「ダーツ」「ミニゲーム」の枠に分け、枠の中はゲームの種類ごとに並べる。
     * 番号は呼び出した順（先に呼んだ番号が先）。
     *
     * @return array{groups: list<array{key: string, label: string, caption: string, lanes: list<array{game: string, label: string, numbers: list<int>}>}>, updated_at: string}
     */
    private function payload(): array
    {
        $games = GameType::enabled();
        $deadline = now()->subMinutes((int) config('ticket.call_timeout_minutes'));

        $calling = Reservation::query()
            ->where('status', ReservationStatus::Calling)
            ->where('called_at', '>', $deadline)
            ->whereIn('game_type', array_map(fn (GameType $game) => $game->value, $games))
            ->orderBy('called_at')
            ->orderBy('id')
            ->get(['id', 'game_type'])
            ->groupBy(fn (Reservation $reservation) => $reservation->game_type->value);

        $groups = [];
        foreach ($games as $game) {
            $key = $game->group();
            $groups[$key] ??= [
                'key' => $key,
                'label' => $game->groupLabel(),
                'caption' => $game->caption(),
                'lanes' => [],
            ];
            $groups[$key]['lanes'][] = [
                'game' => $game->value,
                'label' => $game->label(),
                'numbers' => ($calling[$game->value] ?? collect())->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            ];
        }

        return [
            'groups' => array_values($groups),
            'updated_at' => now()->format('H:i:s'),
        ];
    }
}
