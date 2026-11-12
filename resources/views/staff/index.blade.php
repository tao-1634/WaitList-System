@extends('layouts.app')

@section('title', '店舗画面')

@section('content')
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">店舗画面</h1>
        <a href="{{ route('staff.scan') }}" class="btn btn-primary">入店照合（QR読み取り）</a>
    </div>

    {{-- この中身は、staff-board.js が数秒おきに最新のものへ差し替える --}}
    <div id="board" data-url="{{ route('staff.board') }}" data-interval="{{ config('ticket.poll_interval_seconds') }}">
        @include('staff._board')
    </div>
@endsection
