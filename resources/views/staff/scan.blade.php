@extends('layouts.app')

@section('title', '入店照合')

@section('content')
    @include('staff._nav')

    <div id="scanner" class="mx-auto max-w-md space-y-5">
        <h1 class="text-2xl font-bold">入店照合</h1>

        {{-- 照合の結果。入店は緑、満台で待ってもらうときは茶色、失敗は赤で大きく出す。 --}}
        <div id="scan-result" role="alert" class="hidden rounded-2xl px-5 py-8 text-center text-white">
            <p id="scan-result-message" class="text-3xl font-black"></p>
            <p id="scan-result-detail" class="mt-2 text-lg font-bold"></p>
        </div>

        <section class="card space-y-3">
            <button type="button" id="camera-toggle" class="btn btn-primary w-full">カメラで読み取る</button>
            <p id="camera-note" class="text-sm text-slate-600"></p>
            <video class="hidden w-full rounded-xl bg-black" muted playsinline></video>
            {{-- 照合に成功したとき、カメラの映像のかわりにここへ大きく出す --}}
            <div id="camera-success" class="hidden">
                <div class="flex aspect-[4/3] w-full flex-col items-center justify-center rounded-xl bg-emerald-600 text-white">
                    <svg class="h-24 w-24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M4 12.5l5.5 5.5L20 7" />
                    </svg>
                    <p class="mt-2 text-7xl font-black">成功</p>
                </div>
            </div>
            {{-- 満台だったとき（到着だけ記録した）。成功とは色を変えて、入店ではないことがわかるようにする --}}
            <div id="camera-waiting" class="hidden">
                <div class="flex aspect-[4/3] w-full flex-col items-center justify-center rounded-xl bg-amber-700 text-white">
                    <p class="text-6xl font-black">満台</p>
                    <p class="mt-3 text-xl font-bold">到着を記録しました</p>
                </div>
            </div>
        </section>

        <section class="card">
            <form method="POST" action="{{ route('staff.checkin') }}" class="space-y-3">
                @csrf
                <label for="code" class="field-label">QRリーダーで読む／整理番号を入力する</label>
                <input id="code" name="code" type="text" maxlength="100" autocomplete="off" autofocus class="field-input">
                <button type="submit" class="btn btn-quiet w-full">照合する</button>
            </form>
            <p class="mt-3 text-xs text-slate-500">
                専用のQRリーダーは、この入力欄を選んだ状態で読み取ってください。カメラが使えないときは、整理番号を数字で入力できます。
            </p>
        </section>
    </div>
@endsection
