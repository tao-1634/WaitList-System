@extends('layouts.app')

@section('title', 'スコア入力')

@section('content')
    @include('staff._nav')

    <h1 class="mb-5 text-2xl font-bold">ダーツのスコア入力</h1>

    <div class="space-y-5">
        {{-- ---- 入力フォーム ---- --}}
        <section class="card max-w-xl">
            <form method="POST" action="{{ route('staff.scores.store') }}" class="space-y-5">
                @csrf

                <div>
                    <label for="player" class="field-label">プレイした人</label>
                    <input id="player" name="player" type="text" list="nicknames" maxlength="100" autocomplete="off"
                        required autofocus value="{{ old('player') }}" class="field-input"
                        placeholder="ニックネーム、または会員証QRを読み取る">
                    {{-- 入力中に、登録済みのニックネームが候補として出る --}}
                    <datalist id="nicknames">
                        @foreach ($nicknames as $nickname)
                            <option value="{{ $nickname }}"></option>
                        @endforeach
                    </datalist>
                    <p class="mt-1 text-xs text-slate-500">
                        QRリーダーを使うときは、この欄を選んだ状態で会員証QRを読み取ります。
                    </p>

                    @if ($candidates->isNotEmpty())
                        <p class="mt-3 text-xs font-bold text-slate-600">ダーツをプレイ中・最近プレイした人（押すと入力されます）</p>
                        <div class="mt-1 flex flex-wrap gap-2">
                            @foreach ($candidates as $nickname)
                                <button type="button" class="rounded-full bg-slate-100 px-3 py-1.5 text-sm font-bold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-200"
                                    data-fill-player="{{ $nickname }}">{{ $nickname }}</button>
                            @endforeach
                        </div>
                    @endif
                </div>

                @include('staff.scores._fields', ['score' => null])

                <button type="submit" class="btn btn-primary w-full">記録する</button>
            </form>
        </section>

        {{-- ---- 記録の一覧 ---- --}}
        <section class="card min-w-0">
            <h2 class="text-lg font-bold">記録の一覧（新しい順）</h2>

            @if ($scores->isEmpty())
                <p class="mt-3 text-sm text-slate-500">まだ記録がありません。</p>
            @else
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full min-w-[36rem] text-left text-sm">
                        <thead class="border-b border-slate-300 text-xs text-slate-500">
                            <tr>
                                <th class="py-2 pr-3 font-bold">No.</th>
                                <th class="py-2 pr-3 font-bold">時刻</th>
                                <th class="py-2 pr-3 font-bold">ニックネーム</th>
                                <th class="py-2 pr-3 font-bold">ゲーム</th>
                                <th class="py-2 pr-3 text-right font-bold">本数</th>
                                <th class="py-2 pr-3 text-right font-bold">残り</th>
                                <th class="py-2 pr-3 text-right font-bold">獲得</th>
                                <th class="py-2 pr-3 text-right font-bold">PPD</th>
                                <th class="py-2 font-bold"><span class="sr-only">操作</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($scores as $score)
                                <tr>
                                    <td class="py-2 pr-3 tabular-nums text-slate-500">{{ $score->id }}</td>
                                    <td class="py-2 pr-3 tabular-nums whitespace-nowrap">{{ $score->created_at->format('n/j H:i') }}</td>
                                    <td class="py-2 pr-3 font-bold">{{ $score->user->nickname }}</td>
                                    <td class="py-2 pr-3 tabular-nums">{{ $score->game->label() }}</td>
                                    <td class="py-2 pr-3 text-right tabular-nums">{{ $score->darts_thrown }}</td>
                                    <td class="py-2 pr-3 text-right tabular-nums">{{ $score->remaining_points }}</td>
                                    <td class="py-2 pr-3 text-right tabular-nums">{{ $score->points_scored }}</td>
                                    <td class="py-2 pr-3 text-right font-black tabular-nums">{{ number_format($score->ppd, 2) }}</td>
                                    <td class="py-2 whitespace-nowrap text-right">
                                        <a href="{{ route('staff.scores.edit', $score) }}" class="font-bold text-indigo-700 underline">修正</a>
                                        <form method="POST" action="{{ route('staff.scores.destroy', $score) }}" class="ml-2 inline"
                                            onsubmit="return confirm('No.{{ $score->id }} の記録を削除します。よろしいですか？');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="font-bold text-rose-700 underline">削除</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">{{ $scores->links() }}</div>
            @endif
        </section>
    </div>

    <script>
        // 候補のボタンを押したら、「プレイした人」の欄に入れて、次の入力欄へ進む
        document.querySelectorAll('[data-fill-player]').forEach((button) => {
            button.addEventListener('click', () => {
                document.getElementById('player').value = button.dataset.fillPlayer;
                document.getElementById('darts_thrown').focus();
            });
        });
    </script>
@endsection
