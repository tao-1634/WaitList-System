<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\DartScore;
use App\Services\RankingService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * ダーツのランキングを全員ぶん一覧にするページ（スタッフ専用）。
 *
 * 集計ページには上位だけを出し、全員はこのページで見る。
 * ニックネームで絞り込める（順位は全員の中での順位のまま出す）。
 */
class RankingController extends Controller
{
    public function index(Request $request, RankingService $ranking): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:50'],
        ]);
        $query = trim((string) ($validated['q'] ?? ''));

        $all = $ranking->all();

        // 絞り込み。大文字・小文字、全角・半角のちがいは区別しない（例：「ＡＢＣ」でも「abc」が見つかる）
        $needle = $this->normalize($query);
        $entries = $needle === ''
            ? $all
            : $all->filter(fn (array $entry) => Str::contains($this->normalize($entry['user']->nickname), $needle))->values();

        return view('staff.ranking', [
            'entries' => $entries,
            'total' => $all->count(),
            'scoreCount' => DartScore::count(),
            'query' => $query,
        ]);
    }

    /** 比べるための形にそろえる（全角英数字→半角、カタカナ・ひらがなはそのまま、小文字に） */
    private function normalize(string $text): string
    {
        return mb_strtolower(mb_convert_kana($text, 'as', 'UTF-8'), 'UTF-8');
    }
}
