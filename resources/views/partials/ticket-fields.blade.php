{{-- 整理券の入力項目（ゲームと人数）。マイページの「整理券を受け取る」フォームで使う。
     出店しているゲームが1つだけのときは、最初から選んだ状態にしておく。 --}}
<fieldset class="game-picker">
    <legend>ゲーム種別</legend>
    <div class="game-options">
        @foreach ($games as $index => $game)
            <label class="game-option">
                <input type="radio" name="game_type" value="{{ $game->value }}" required
                    @checked(old('game_type', count($games) === 1 ? $game->value : null) === $game->value)>
                <span class="game-option-content">
                    <span class="game-number">GAME 0{{ $index + 1 }}</span>
                    <span class="game-name">{{ $game->label() }}</span>
                    {{-- 例：「MINIGAME・1回30分・1組100円」。時間・料金が決まっていないゲームは、その部分を出さない --}}
                    <span class="game-description">{{ implode('・', array_filter([
                        strtoupper($game->value),
                        $game->playMinutes() ? "1回{$game->playMinutes()}分" : null,
                        $game->entryFeePerGroup() ? '1組'.number_format($game->entryFeePerGroup()).'円' : null,
                    ])) }}</span>
                </span>
                <span class="game-check" aria-hidden="true">✓</span>
            </label>
        @endforeach
    </div>
</fieldset>

<div class="people-field">
    <label for="party_size">利用人数</label>
    <div class="people-input-wrap">
        <select id="party_size" name="party_size" required>
            @for ($n = 1; $n <= $maxPartySize; $n++)
                <option value="{{ $n }}" @selected((int) old('party_size', 1) === $n)>{{ $n }}人</option>
            @endfor
        </select>
        <span>最大{{ $maxPartySize }}人</span>
    </div>
    <p>ご利用人数は1〜{{ $maxPartySize }}人から選択できます。</p>
</div>
