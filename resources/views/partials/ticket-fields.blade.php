{{-- 整理券の入力項目（ゲームと人数）。マイページの「整理券を受け取る」フォームで使う。
     出店しているゲームが1つだけのときは、最初から選んだ状態にしておく。
     人数の上限はゲームごと（例：テーブルサッカーは2人まで）。ゲームを選ぶと、上限を超える人数は選べなくなる（party-size.js）。
     上限を超える人数が送られてきても、サーバー側（ReservationService::create）で止める。 --}}
<fieldset class="game-picker">
    <legend>ゲーム種別</legend>
    <div class="game-options">
        @foreach ($games as $index => $game)
            <label class="game-option">
                <input type="radio" name="game_type" value="{{ $game->value }}" required
                    data-max-party="{{ $game->maxPartySize() }}"
                    @checked(old('game_type', count($games) === 1 ? $game->value : null) === $game->value)>
                <span class="game-option-content">
                    <span class="game-number">GAME {{ sprintf('%02d', $index + 1) }}</span>
                    <span @class(['game-name', 'game-name-long' => mb_strlen($game->label()) > 5])>{{ $game->label() }}</span>
                    {{-- 例：「MINIGAME・2台・最大4人・1回30分・1人100円」。時間・料金が決まっていないゲームは、その部分を出さない --}}
                    <span class="game-description">{{ implode('・', array_filter([
                        $game->caption(),
                        $game->isMinigame() ? "{$game->tables()}台" : null,
                        "最大{$game->maxPartySize()}人",
                        $game->playMinutes() ? "1回{$game->playMinutes()}分" : null,
                        $game->entryFeePerPerson() ? '1人'.number_format($game->entryFeePerPerson()).'円' : null,
                    ])) }}</span>
                    {{-- いまの待ち（この画面を開いた時点）。ReservationService::waitingCounts --}}
                    @isset($waitingCounts[$game->value])
                        <span class="game-waiting" data-waiting-game="{{ $game->value }}">いま <span class="game-waiting-count">@include('partials.waiting-now', ['counts' => $waitingCounts[$game->value]])</span></span>
                    @endisset
                </span>
                <span class="game-check" aria-hidden="true">✓</span>
            </label>
        @endforeach
    </div>
    @if (collect($games)->filter(fn ($game) => $game->isMinigame())->count() > 1)
        {{-- ミニゲームは種類ごとに順番待ち。整理券は、ミニゲームの中で1枚だけ --}}
        <p class="mt-2 text-sm text-slate-600">ミニゲームは、遊びたい種類を1つ選んでください（ミニゲームの整理券は1人1枚までです）。</p>
    @endif
    @isset($waitingCounts)
        <p class="mt-2 text-sm text-slate-600">「いま○組待ち」は、この画面を開いたときの順番待ちの組数です（呼び出し中・プレイ中の組は含みません）。</p>
    @endisset
</fieldset>

<div class="people-field" data-party-size>
    <label for="party_size">利用人数</label>
    <div class="people-input-wrap">
        <select id="party_size" name="party_size" required>
            @for ($n = 1; $n <= $maxPartySize; $n++)
                <option value="{{ $n }}" @selected((int) old('party_size', 1) === $n)>{{ $n }}人</option>
            @endfor
        </select>
        <span data-party-size-max>最大{{ $maxPartySize }}人</span>
    </div>
    <p data-party-size-note>ご利用人数は1〜{{ $maxPartySize }}人から選択できます（ゲームによって上限が違います）。</p>
    @if (collect($games)->contains(fn ($game) => $game->entryFeePerPerson()))
        {{-- 料金は人数分。会計は入店のときにスタッフへ --}}
        <p class="font-bold text-slate-900">料金は人数分（1人あたりの金額 × 人数）です。入店のときにスタッフへお支払いください。</p>
    @endif
</div>
