{{-- ゲームの選択（新規入力と修正の両方で使う）。$score は修正のときだけ渡される。 --}}
@php
    // 入力エラーで戻ってきたときの値。数字でないもの（配列を送りつけられた場合など）は使わない。
    // そのまま {{ }} に渡すと、配列は文字にできずに画面が500エラーになるため。
    $oldNumber = fn (string $key, int|string|null $default) => is_numeric($value = old($key, $default)) ? $value : $default;

    // 選べるゲームが1つだけ（2026年度は301だけ）なら、それを選んだ状態にする
    $currentGame = (int) $oldNumber('game', $score?->game->value ?? $games[0]->value);
@endphp

<fieldset>
    <legend class="field-label">ゲーム</legend>
    <div @class(['grid gap-3', 'grid-cols-2' => count($games) > 1])>
        @foreach ($games as $game)
            <label class="flex min-h-12 cursor-pointer items-center justify-center rounded-lg bg-white px-3 text-lg font-black tabular-nums ring-1 ring-slate-300 has-checked:bg-indigo-50 has-checked:text-indigo-800 has-checked:ring-2 has-checked:ring-indigo-600">
                <input type="radio" name="game" value="{{ $game->value }}" class="sr-only" required
                    @checked($currentGame === $game->value)>
                {{ $game->label() }}
            </label>
        @endforeach
    </div>
</fieldset>
