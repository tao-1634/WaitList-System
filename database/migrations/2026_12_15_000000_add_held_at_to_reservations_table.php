<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 呼び出しの「保留」を記録する列を足す。
 *
 *   - held_at … スタッフが「保留」を押した日時。保留していなければ NULL。
 *     例：ミニゲームのプレイ中にダーツの順番が来たが、お客様がミニゲームを続けたいとき。
 *     保留した整理券は、呼び出し中から順番待ち（reserved）に戻り、順番待ちの最優先になる
 *     （保留した順に、ほかの順番待ちより先に呼ばれる）。もう一度呼び出したら NULL に戻す。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dateTime('held_at')->nullable()->after('arrived_at');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('held_at');
        });
    }
};
