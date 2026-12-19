@extends('layouts.app')

@section('title', 'マイページ')

@php
    use App\Enums\ReservationStatus;
@endphp

@section('content')
    {{--
        デザインはチーム（5.1 担当）の festival-theme.css / dashboard.css。
        id="dashboard" と data-* は resources/js/dashboard.js が使う（数秒おきに状態を確認し、変わったら読み直す）。
        並び順（HTMLの順）は、スマホで上から見る順。パソコンでは2列になる（左：整理券・同行者、右：会員証QR）。
    --}}
    {{--
        ダーツとミニゲームの整理券は、1枚ずつ同時に持てる。持っている整理券を1枚ずつカードにして並べる
        （呼び出し中のものが先。DashboardController::show の $entries）。
    --}}
    <section id="dashboard" class="dashboard-content"
        data-status-url="{{ route('dashboard.status') }}"
        data-state="{{ $stateKey }}"
        data-members="{{ $membersKey }}"
        data-interval="{{ config('ticket.poll_interval_seconds') }}"
        aria-label="マイページ">

        <div class="dashboard-heading">
            {{-- 見出しの「マイページ」は、上のメニューと重なるので出さない（ページの名前はタブのタイトルに出る） --}}
            <p>{{ $user->nickname }} さんの整理券です。</p>
        </div>

        @include('partials.guest-nav')

        @php
            // 左の列（パソコン）に並ぶカードの数：整理券 ＋ 同行者の登録 ＋ 整理券を受け取る。会員証QRはこの行数ぶん右に伸ばす
            $leftCards = $entries->count()
                + $entries->filter(fn ($e) => $e['own'] && $e['ticket']->companionLimit() > 0)->count()
                + ($availableGames ? 1 : 0)
                + ($standing || $showRanking ? 1 : 0);
        @endphp
        <div class="dashboard-grid" style="--rows: {{ max(1, $leftCards) }}">

        @foreach ($entries as $entry)
            @php
                $ticket = $entry['ticket'];
                $own = $entry['own'];
                $waitingAhead = $entry['waitingAhead'];
                $inviteUrl = $entry['inviteUrl'];
                $inviteQrSvg = $entry['inviteQrSvg'];
                $game = $ticket->game_type;
            @endphp

            {{-- ---- 整理券（いちばん大事なので、いちばん上に出す）。同行者には、組の整理券を出す ---- --}}
            <section class="dashboard-card queue-card" aria-labelledby="ticket-status-title-{{ $ticket->id }}">
                <div class="dashboard-card-heading">
                    <p class="eyebrow">YOUR PLACE IN LINE</p>
                    <h2 id="ticket-status-title-{{ $ticket->id }}">{{ $game->label() }}の整理券</h2>
                    @unless ($own)
                        <p>
                            <span class="mr-1 inline-block rounded-lg bg-indigo-50 px-2.5 py-0.5 font-bold text-indigo-800">同行者として参加中</span>
                            <span class="font-bold text-slate-700">{{ $ticket->user->nickname }}様の組</span>
                        </p>
                    @endunless
                </div>

                <div class="queue-number-card">
                    <span>整理番号</span>
                    <strong class="tabular-nums">{{ $ticket->id }}</strong>
                    <span class="ticket-game">{{ $game->label() }}・{{ $ticket->party_size }}名@if ($fee = $ticket->entry_fee ?? $ticket->entryFeeQuote())・料金 {{ number_format($fee) }}円{{ ($perPerson = $ticket->paidFeePerPerson()) !== null ? '（1人'.number_format($perPerson).'円）' : '' }}@endif</span>
                </div>

                @include('partials.ticket-status', ['isCompanion' => ! $own])

                @if ($own)
                    {{-- 取り消せるのは、店に到着する前（順番待ち・呼び出し中）だけ。サーバー側の ReservationService::cancel でも同じ判定をしている --}}
                    @if (in_array($ticket->status, [ReservationStatus::Reserved, ReservationStatus::Calling], true))
                        <form method="POST" action="{{ route('reservations.cancel') }}" class="mt-4"
                            onsubmit="return confirm(@js("{$game->label()}の整理券を取り消します。よろしいですか？"));">
                            @csrf
                            <input type="hidden" name="game_type" value="{{ $game->value }}">
                            <button type="submit" class="btn btn-danger w-full">{{ $game->label() }}の整理券を取り消す</button>
                        </form>
                    @endif
                @else
                    <p class="ticket-status-message">入店のときは、あなたの会員証QRでも、代表の{{ $ticket->user->nickname }}様の会員証QRでも照合できます。</p>
                    {{-- まちがえて参加したときに抜けられる。入店から5分を過ぎたら抜けられない（サーバー側の ReservationService::leave でも同じ判定） --}}
                    @if ($ticket->companionRemovalBlockedReason() === null)
                        <form method="POST" action="{{ route('companions.leave') }}" class="mt-4"
                            onsubmit="return confirm('この組から抜けます。よろしいですか？');">
                            @csrf
                            <input type="hidden" name="game_type" value="{{ $game->value }}">
                            <button type="submit" class="btn btn-quiet w-full">この組から抜ける</button>
                        </form>
                    @endif
                @endif
            </section>

            {{-- 会員証QR。呼ばれたらすぐ見せられるように、最初の整理券（呼び出し中のものが先）のすぐ下に出す --}}
            @if ($loop->first)
                @include('partials.member-qr')
            @endif

            {{-- ---- 同行者の登録（代表者で、2名以上の組のときだけ） ---- --}}
            @if ($own && $ticket->companionLimit() > 0)
                {{-- data-companions は dashboard.js で使う（同行者が参加したら、自動で読み直してこの場所を目立たせる） --}}
                <section id="companions-{{ $ticket->id }}" data-companions class="dashboard-card companions-card scroll-mt-4" aria-labelledby="companions-title-{{ $ticket->id }}">
                    <div class="dashboard-card-heading">
                        <p class="eyebrow">PARTY MEMBERS</p>
                        <h2 id="companions-title-{{ $ticket->id }}">同行者の登録（{{ $game->label() }}）</h2>
                        <p>同じ組の方も登録すると、呼び出しが同行者の方のスマホにも表示されます。ダーツのスコアも記録しやすくなります。</p>
                    </div>

                    @if ($inviteQrSvg)
                        {{--
                            同行者用QRコードは、ボタンを押したときだけ出す。
                            いつも出しておくと、すぐ上の会員証QRとまちがえやすいため。
                            <details> は、HTMLに標準で用意されている「開く・閉じる」の部品（JavaScriptは使わない）。
                        --}}
                        <details id="invite-details-{{ $ticket->id }}" data-invite-details class="group mt-4">
                            <summary class="btn btn-primary w-full cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                                <span class="group-open:hidden">同行者用QRコードを表示する</span>
                                <span class="hidden group-open:inline">同行者用QRコードを閉じる</span>
                            </summary>

                            {{-- 会員証QRと見分けられるように、点線の枠と色を変える --}}
                            <div class="mt-4 rounded-lg border-2 border-dashed border-indigo-300 bg-indigo-50 p-4 text-center">
                                <p class="font-bold text-indigo-900">同行者用QRコード</p>
                                <p class="mt-1 text-xs text-indigo-900">
                                    同じ組の方に、スマホのカメラで読み取ってもらってください。<br>
                                    お店のスタッフに見せるQRコードではありません。
                                </p>
                                <div class="mx-auto mt-3 w-48 max-w-full rounded-lg bg-[#fff] p-2 [&>svg]:h-auto [&>svg]:w-full">
                                    {{-- ライブラリが作ったSVG。中身はこのサイトのURL（ランダムな文字列入り）だけなので、そのまま出力してよい。 --}}
                                    {!! $inviteQrSvg !!}
                                </div>
                                <p class="mt-2 text-xs text-slate-500">読み取れないときは、このURLを送ってください</p>
                                <p class="mt-1 break-all text-xs text-slate-700">{{ $inviteUrl }}</p>
                            </div>
                        </details>
                    @else
                        @if ($ticket->status === ReservationStatus::Entering)
                            {{-- 入店したあと。同行者用QRコードは出さない --}}
                            <p class="mt-4 rounded-lg bg-slate-50 px-4 py-3 text-sm font-bold text-slate-700 ring-1 ring-slate-200">入店したため、同行者は追加できません。</p>
                        @elseif ($ticket->member_checked_out_at)
                            {{-- スタッフが組の1人を途中退店にしたあと。同行者用QRコードは出さない --}}
                            <p class="mt-4 rounded-lg bg-slate-50 px-4 py-3 text-sm font-bold text-slate-700 ring-1 ring-slate-200">途中退店があったため、同行者は追加できません。</p>
                        @else
                            <p class="mt-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-900 ring-1 ring-emerald-200">人数分の同行者が登録されました。</p>
                        @endif
                    @endif

                    {{-- 全員の登録が入店の条件（config ticket.require_companions）。入店する前だけ、足りない人数を知らせる --}}
                    @if (config('ticket.require_companions') && $ticket->status !== ReservationStatus::Entering && ($missing = $ticket->unregisteredCount()) > 0)
                        <p class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm font-bold text-amber-900 ring-1 ring-amber-300">
                            あと{{ $missing }}名の登録が必要です。組の全員が登録するまで、入店できません。<br>
                            <span class="font-normal">来られなくなった方がいるときは、入店のときにスタッフに伝えてください。</span>
                        </p>
                    @endif

                    <h3 class="mt-5 text-sm font-bold text-slate-700">
                        登録済みの同行者（{{ $ticket->companions->count() }} / {{ $ticket->companionLimit() }}人）
                    </h3>
                    <ul class="mt-2 space-y-2">
                        @forelse ($ticket->companions as $companion)
                            <li class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2 ring-1 ring-slate-200">
                                <span class="min-w-0 truncate font-bold">{{ $companion->nickname }}様</span>
                                {{--
                                    知らない人が参加してしまったときなどに外せる。外すと、上のQRコードは新しいものに変わる。
                                    入店から5分を過ぎたら外せない（サーバー側の ReservationService::removeCompanion でも同じ判定）
                                --}}
                                @if ($ticket->companionRemovalBlockedReason() === null)
                                <form method="POST" action="{{ route('companions.remove', $companion) }}" class="shrink-0"
                                    {{--
                                        @js は、JavaScript の文字列として安全な形に変換する。
                                        {{ }} はHTML用のエスケープなので、ここ（onsubmit の中の JavaScript）では足りない
                                        （ブラウザが &#039; を ' に戻してから JavaScript を動かすため）。
                                    --}}
                                    onsubmit="return confirm(@js("{$companion->nickname}様を、同行者から外します。同行者用QRコードは新しいものに変わります。よろしいですか？"));">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-sm font-bold text-rose-700 underline">外す</button>
                                </form>
                                @endif
                            </li>
                        @empty
                            <li class="text-sm text-slate-500">まだいません。</li>
                        @endforelse
                    </ul>
                </section>
            @endif
        @endforeach

        @if ($entries->isEmpty())
            {{-- 会員証QR。入店やスコアの記録で見せるので、整理券のボタンより上（パソコンでは左）に出す --}}
            @include('partials.member-qr')
        @endif

        {{--
            ---- まだ受け取れるゲームがあるとき（整理券をまだ持っていない、またはほかのゲームの整理券も受け取れる） ----
            整理券は、ここでは発行しない。ボタンを押すと、ゲームと人数を選ぶ画面に移る（2段階）。
            まちがえて押しても、次の画面の「戻る」で引き返せる。
        --}}
        @if ($availableGames)
            @php
                // ミニゲームの種類が全部まだ受け取れるときは、まとめて「ミニゲーム」と出す（例：「ダーツ・ミニゲーム」）。
                // どれかを持っているときは、残りの種類を名前で出す（例：「ビリヤード・エアホッケー」）
                $enabledGames = \App\Enums\GameType::enabled();
                $availableNames = implode('・', array_values(array_unique(array_map(function ($g) use ($availableGames, $enabledGames) {
                    $sameKind = array_filter($enabledGames, fn ($e) => $e->group() === $g->group());
                    $allAvailable = count(array_filter($sameKind, fn ($e) => in_array($e, $availableGames, true))) === count($sameKind);

                    return $allAvailable ? $g->groupLabel() : $g->label();
                }, $availableGames))));
            @endphp
            <section class="dashboard-card queue-card" aria-labelledby="reserve-title">
                <div class="dashboard-card-heading">
                    <p class="eyebrow">TICKET RESERVATION</p>
                    @if ($entries->isEmpty())
                        <h2 id="reserve-title">整理券</h2>
                        <p>{{ $availableNames }}の順番待ちをするときは、代表の方1人が受け取ってください。</p>
                    @else
                        <h2 id="reserve-title">{{ $availableNames }}の整理券</h2>
                        <p>順番を待つあいだに、{{ $availableNames }}の整理券も受け取れます。</p>
                    @endif
                </div>

                {{-- 前回の整理券の結果（不在で取り消された、など） --}}
                @if ($last)
                    <div class="queue-number-card px-4 text-center">
                        <span>前回の整理券（{{ $last->id }}番・{{ $last->game_type->label() }}）</span>
                        <span class="mt-2 text-sm font-bold">
                            @switch($last->status)
                                @case(ReservationStatus::Leaving)
                                    ご利用ありがとうございました。
                                    @break
                                @case(ReservationStatus::Absence)
                                    お呼び出しから{{ config('ticket.call_timeout_minutes') }}分が過ぎたため、取り消されました。
                                    @break
                                @default
                                    取り消しました。
                            @endswitch
                        </span>
                    </div>
                @endif

                {{-- いまの待ち（ゲームごと）。整理券を受け取る前に、混み具合がわかるように。組数と人数だけを出す --}}
                @if ($waitingCounts)
                    <div class="waiting-now" aria-label="いまの待ち">
                        <p class="waiting-now-title">いまの待ち<span>（このページを開いた時点）</span></p>
                        <ul>
                            @foreach ($availableGames as $game)
                                <li>
                                    <span>{{ $game->label() }}</span>
                                    <strong>@include('partials.waiting-now', ['counts' => $waitingCounts[$game->value]])</strong>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($isOpen)
                    <a href="{{ route('reservations.create') }}" class="primary-button dashboard-action">
                        {{ $entries->isEmpty() ? '整理券を受け取る' : "{$availableNames}の整理券を受け取る" }} <span aria-hidden="true">→</span>
                    </a>
                @else
                    <p class="ticket-status-message font-bold text-rose-700">ただいま受付時間外です。</p>
                    @if ($receptionLabels)
                        <p class="ticket-status-message">受付時間：{{ implode(' ／ ', $receptionLabels) }}</p>
                    @endif
                @endif
            </section>
        @endif

        {{--
            ---- ダーツの自分の順位 ----
            ランキングのページ（上位10人）に載っていない人も、ここで自分の順位がわかる。
            順位の決め方は RankingService（1人につき自己ベストのPPDで決める）。
        --}}
        @if ($standing || $showRanking)
            <section class="dashboard-card" aria-labelledby="my-rank-title">
                <div class="dashboard-card-heading">
                    <p class="eyebrow">YOUR RANK</p>
                    <h2 id="my-rank-title">ダーツの順位</h2>
                </div>
                @if (config('ticket.ranking_daily', true))
                    <p class="mb-4 text-xs text-slate-500">ランキングは日ごと。今日（{{ now()->format('n/j') }}）の記録だけで順位を付けています。</p>
                @endif

                {{--
                    ---- ランキングの景品の案内（RankingPrize） ----
                    締め切り前は「○時で締め切り・○位までに景品」、締め切ったら受け取り時間を出す。
                    景品の対象（○位以内）の人には、目立つ枠で出す。
                --}}
                @if ($prize)
                    @php
                        $prizeRanks = $prize['ranks'] > 1 ? "1〜{$prize['ranks']}位" : '1位';
                        $pickupTime = "{$prize['pickup_start']}〜{$prize['pickup_end']}";
                    @endphp
                    @if ($prize['phase'] === \App\Services\RankingPrize::ENDED)
                        <p class="mb-4 rounded-lg bg-sky-50 p-3 text-sm text-sky-900 ring-1 ring-sky-200">
                            本日のランキングの景品の受け取りは、{{ $prize['pickup_end'] }}で終了しました。
                        </p>
                    @elseif ($prize['winner'])
                        <div class="mb-4 rounded-lg bg-amber-50 p-4 text-amber-900 ring-2 ring-amber-200" data-prize="winner">
                            @if ($prize['phase'] === \App\Services\RankingPrize::BEFORE_CLOSE)
                                <p class="text-base font-black">🏆 いま景品圏内！</p>
                                <p class="mt-1 text-sm">
                                    {{ $prize['close_at'] }}の締め切りで{{ $prizeRanks }}に入っていれば景品がもらえるよ。
                                    <strong class="tabular-nums">{{ $pickupTime }}</strong>にお店へ受け取りに来てね。
                                </p>
                            @else
                                <p class="text-lg font-black">🎉 景品の対象です！</p>
                                <p class="mt-1 text-sm">
                                    <strong class="text-base tabular-nums">{{ $pickupTime }}</strong>にお店へ景品を受け取りに来てね。
                                    受け取るときに、このマイページをスタッフに見せてね。
                                </p>
                            @endif
                        </div>
                    @elseif ($prize['phase'] === \App\Services\RankingPrize::BEFORE_CLOSE)
                        <p class="mb-4 rounded-lg bg-sky-50 p-3 text-sm text-sky-900 ring-1 ring-sky-200" data-prize="info">
                            🎁 ランキングは本日<strong class="tabular-nums">{{ $prize['close_at'] }}</strong>で締め切り。{{ $prizeRanks }}の人には景品があるよ！
                            入った人は<strong class="tabular-nums">{{ $pickupTime }}</strong>にお店へ受け取りに来てね。
                        </p>
                    @else
                        <p class="mb-4 rounded-lg bg-sky-50 p-3 text-sm text-sky-900 ring-1 ring-sky-200" data-prize="info">
                            本日のランキングは{{ $prize['close_at'] }}で締め切りました。{{ $prizeRanks }}の人は、<strong class="tabular-nums">{{ $pickupTime }}</strong>にお店へ景品を受け取りに来てね。
                        </p>
                    @endif
                @endif

                @if ($standing)
                    @php
                        $myBest = $standing['entry']['best'];
                        $above = $standing['above'];
                    @endphp
                    <div class="queue-number-card">
                        <span>あなたの順位</span>
                        <strong class="tabular-nums">{{ $standing['entry']['rank'] }}<span class="ml-1 text-base tracking-normal">位</span></strong>
                        <span class="ticket-game">参加 {{ $standing['total'] }}人中</span>
                        <span class="ticket-game">
                            {{ config('ticket.ranking_daily', true) ? '今日のベスト' : '自己ベスト' }} PPD <span class="text-base font-black tabular-nums text-slate-900">{{ number_format($myBest->ppd, 2) }}</span>
                        </span>
                        <span class="ticket-game">
                            {{ $myBest->game->label() }}・{{ $myBest->points_scored }}点 ÷ {{ $myBest->darts_thrown }}本・プレイ{{ $standing['entry']['plays'] }}回
                        </span>
                    </div>

                    @if ($above)
                        {{-- 1つ上の順位に並ぶには、PPDがあといくつ要るか（小数第2位で表示するので、表示の上でも差が0.01以上になるように切り上げる） --}}
                        <p class="ticket-status-message">
                            {{ $above['rank'] }}位まで、あと PPD <span class="font-black tabular-nums">{{ number_format(max(0.01, ceil(($above['best']->ppd - $myBest->ppd) * 100) / 100), 2) }}</span>
                        </p>
                    @else
                        <p class="ticket-status-message font-bold">いま1位です！</p>
                    @endif
                @else
                    <p class="ticket-status-message">
                        {{ config('ticket.ranking_daily', true) ? '今日はまだ記録がありません。' : 'まだ記録がありません。' }}ダーツをプレイしたあと、スタッフに会員証QRを見せると記録されて、ここに順位が出ます。
                    </p>
                @endif

                {{-- ---- 1回ごとの記録（1回目、2回目…）。自己ベストの回に印を付ける ---- --}}
                @if ($myScores->isNotEmpty())
                    @php $bestId = $standing['entry']['best']->id ?? null; @endphp
                    <h3 class="mt-5 text-sm font-bold text-slate-700">1回ごとの記録（{{ $myScores->count() }}回）</h3>
                    <ol class="mt-2 divide-y divide-slate-200 rounded-lg ring-1 ring-slate-200">
                        @foreach ($myScores as $score)
                            @php $isBest = $score->id === $bestId; @endphp
                            <li @class(['flex items-center gap-3 px-3 py-2.5', 'bg-amber-50' => $isBest])>
                                <span class="w-12 shrink-0 text-sm font-black tabular-nums">{{ $loop->iteration }}回目</span>
                                <span class="min-w-0 flex-1 text-xs text-slate-600">
                                    <span class="block tabular-nums">{{ $score->created_at->format('n/j H:i') }}・{{ $score->game->label() }}</span>
                                    <span class="block tabular-nums">{{ $score->points_scored }}点 ÷ {{ $score->darts_thrown }}本・{{ $score->finished() ? '上がり' : "残り{$score->remaining_points}点" }}</span>
                                </span>
                                <span class="shrink-0 text-right">
                                    @if ($isBest)<span class="block text-[10px] font-bold text-amber-700">{{ config('ticket.ranking_daily', true) ? '今日のベスト' : '自己ベスト' }}</span>@endif
                                    <span class="text-xs text-slate-500">PPD</span>
                                    <span class="text-lg font-black tabular-nums">{{ number_format($score->ppd, 2) }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ol>
                @endif

                <a href="{{ route('ranking') }}" class="btn btn-quiet mt-4 w-full">上位のランキングを見る</a>
            </section>
        @endif
        </div>
    </section>
@endsection
