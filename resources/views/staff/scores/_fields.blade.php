{{-- スコアの入力項目（新規入力と修正の両方で使う）。$score は修正のときだけ渡される。 --}}
@php
    // 入力エラーで戻ってきたときの値。数字でないもの（配列を送りつけられた場合など）は使わない。
    // そのまま {{ }} に渡すと、配列は文字にできずに画面が500エラーになるため。
    $oldNumber = fn (string $key, int|string|null $default) => is_numeric($value = old($key, $default)) ? $value : $default;
@endphp

@include('staff.scores._game')

<div class="grid grid-cols-2 gap-3">
    <div>
        <label for="rounds" class="field-label">ラウンド数</label>
        <input id="rounds" name="rounds" type="number" inputmode="numeric" min="1" max="333" required
            value="{{ $oldNumber('rounds', $score?->rounds()) }}" class="field-input">
    </div>
    <div>
        <label for="remaining_points" class="field-label">残りの点数</label>
        <input id="remaining_points" name="remaining_points" type="number" inputmode="numeric" min="0" max="{{ max(array_map(fn ($g) => $g->startPoints(), $games)) }}" required
            value="{{ $oldNumber('remaining_points', $score?->remaining_points) }}" class="field-input">
    </div>
</div>
<p class="text-xs text-slate-500">
    ラウンド数と残りの点数は、ダーツマシンに出ている数字をそのまま入力します。上がった人は 0。<br>
    獲得した点数（ゲームの点数 − 残り）とPPD（獲得した点数 ÷ 投げた本数）は、自動で計算されます。投げた本数は「ラウンド数 × 3」で数えます。
</p>
