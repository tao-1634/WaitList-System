<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 途中退店（スタッフが組の1人だけを退店にした）の記録。
 *
 *   - reservations.member_checked_out_at … 組のだれかを、最初に途中退店にした日時。途中退店がなければ null。
 *
 * 途中退店があった整理券には、あとから同行者を登録できないようにする
 * （抜けた人の代わりに、別の人を入れて遊べてしまうのを防ぐため）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dateTime('member_checked_out_at')->nullable()->after('checked_out_at');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('member_checked_out_at');
        });
    }
};
