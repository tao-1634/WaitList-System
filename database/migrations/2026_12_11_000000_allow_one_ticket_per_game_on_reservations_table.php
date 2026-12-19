<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 「1アカウント1枚」を「1アカウント・1ゲームにつき1枚」に変える。
 * ダーツの順番を待つあいだに、ミニゲームの整理券も持てるようにするため。
 *
 * active_user_id（終わっていない整理券のときだけ user_id が入る列）の UNIQUE 制約を、
 * (active_user_id, game_type) の組み合わせの UNIQUE 制約に置き換える。
 * 同じゲームの整理券を2枚持つことは、これまでどおりDBそのものが止める。
 */
return new class extends Migration
{
    public function up(): void
    {
        // 先に新しい制約を足してから、古い制約を外す（あいだに守られない時間を作らない）
        Schema::table('reservations', function (Blueprint $table) {
            $table->unique(['active_user_id', 'game_type']);
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropUnique(['active_user_id']);
        });
    }

    public function down(): void
    {
        // 2つのゲームの整理券を同時に持っている人がいると、戻せない（UNIQUE制約違反で止まる）
        Schema::table('reservations', function (Blueprint $table) {
            $table->unique(['active_user_id']);
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropUnique(['active_user_id', 'game_type']);
        });
    }
};
