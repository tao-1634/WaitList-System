@extends('layouts.app')

@section('title', '入店照合')

@section('content')
    @include('staff._nav')

    <div id="scanner" class="mx-auto max-w-md space-y-5">
        @include('staff._heading', ['eyebrow' => 'CHECK-IN', 'title' => '入店照合'])

        {{-- カメラを画面いっぱいに出す、スキャンのためだけの画面へ --}}
        <a href="{{ route('staff.scan.full') }}" class="btn btn-primary w-full">スキャン専用の画面を開く（カメラを大きく表示）</a>

        {{-- 照合の音（成功・満台・失敗で別の音）。動きは resources/js/scan-sound.js --}}
        <button type="button" id="scan-sound" aria-pressed="false" class="btn btn-quiet w-full">
            <span data-sound-icon aria-hidden="true">🔇</span><span data-sound-label class="ml-1">タップして音をオン</span>
        </button>

        <section class="card space-y-3">
            <button type="button" id="camera-toggle" class="btn btn-quiet w-full">カメラで読み取る</button>
            <p id="camera-note" class="text-sm text-slate-600"></p>
            <video class="hidden w-full rounded-lg bg-black" muted playsinline></video>
            {{-- 内側と外側のカメラの切り替え。カメラが動いているあいだだけ出る。選んだ向きは端末が覚える。 --}}
            <button type="button" id="camera-switch" class="btn btn-quiet hidden w-full"></button>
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

    @include('staff._scan-dialog')
@endsection
