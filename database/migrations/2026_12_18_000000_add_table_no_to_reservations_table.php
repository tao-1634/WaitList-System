<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * どの台で遊んでいるかを記録する列を足す。
 *
 *   - table_no … 入店したときに割り当てた台の番号（そのゲームの中で 1〜台数）。
 *     入店するときに、空いている台のうち番号のいちばん小さい台を自動で入れる。
 *     スタッフは店舗画面で付け替えられる（ほかの組がいる台を選ぶと、2組の台を入れ替える）。
 *     入店前の整理券と、この列を足す前に入店した整理券は NULL（店舗画面で「台が未設定」と出る）。
 *     退店したあとも、どの台で遊んだかの記録として残す（今どの台が使われているかは、プレイ中の整理券だけで見る）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->unsignedTinyInteger('table_no')->nullable()->after('checked_in_at');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('table_no');
        });
    }
};
