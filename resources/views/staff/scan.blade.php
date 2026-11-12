@extends('layouts.app')

@section('title', '入店照合')

@section('content')
    <div id="scanner" class="mx-auto max-w-md space-y-5">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-2xl font-bold">入店照合</h1>
            <a href="{{ route('staff.index') }}" class="btn btn-quiet">店舗画面へ戻る</a>
        </div>

        {{-- 照合の結果。成功は緑、失敗は赤で大きく出す。 --}}
        <div id="scan-result" role="alert" class="hidden rounded-2xl px-5 py-8 text-center text-white">
            <p id="scan-result-message" class="text-3xl font-black"></p>
            <p id="scan-result-detail" class="mt-2 text-lg font-bold"></p>
        </div>

        <section class="card space-y-3">
            <button type="button" id="camera-toggle" class="btn btn-primary w-full">カメラで読み取る</button>
            <p id="camera-note" class="text-sm text-slate-600"></p>
            <video class="hidden w-full rounded-xl bg-black" muted playsinline></video>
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
