@extends('layouts.app')

@section('title', 'スコアの修正')

@section('content')
    @include('staff._nav')

    <div class="mx-auto max-w-md">
        @include('staff._heading', [
            'eyebrow' => 'EDIT SCORE',
            'title' => 'スコアの修正',
            'description' => "No.{$score->id}・{$score->user->nickname}様・{$score->created_at->format('n/j H:i')} の記録",
        ])

        <form method="POST" action="{{ route('staff.scores.update', $score) }}" class="card space-y-5">
            @csrf
            @method('PUT')

            @include('staff.scores._fields')

            <button type="submit" class="btn btn-primary w-full">修正を保存する</button>
            <a href="{{ route('staff.scores.index') }}" class="btn btn-quiet w-full">やめる</a>
        </form>

        <p class="mt-4 text-xs text-slate-500">
            プレイした人をまちがえたときは、この記録を削除して、入力し直してください。
        </p>
    </div>
@endsection
