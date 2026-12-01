@extends('layouts.app')

@section('title', '店舗画面')

@section('content')
    @include('staff._nav')

    @include('staff._heading', ['eyebrow' => 'STORE BOARD', 'title' => '店舗画面'])

    {{-- この中身は、staff-board.js が数秒おきに最新のものへ差し替える --}}
    <div id="board" data-url="{{ route('staff.board') }}" data-interval="{{ config('ticket.poll_interval_seconds') }}">
        @include('staff._board')
    </div>
@endsection
