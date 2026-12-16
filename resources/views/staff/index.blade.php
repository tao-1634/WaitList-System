@extends('layouts.app')

@section('title', '店舗画面')

@section('content')
    @include('staff._nav')

    @include('staff._heading', ['eyebrow' => 'STORE BOARD', 'title' => '店舗画面'])

    {{-- 店の外のiPadに映す画面の場所。外のiPadではスタッフでログインせず、このURLだけを開く（CallScreenController 参照） --}}
    <p class="mb-4 text-sm text-slate-500">
        店の外のiPad用：<a href="{{ route('calls.screen') }}" class="font-bold text-indigo-700 underline" target="_blank" rel="noopener">呼び出し番号の表示画面</a>
        （{{ preg_replace('#^https?://#', '', route('calls.screen')) }}。外のiPadではログインせずに開いてください）
    </p>

    {{-- この中身は、staff-board.js が数秒おきに最新のものへ差し替える --}}
    <div id="board" data-url="{{ route('staff.board') }}" data-interval="{{ config('ticket.poll_interval_seconds') }}">
        @include('staff._board')
    </div>
@endsection
