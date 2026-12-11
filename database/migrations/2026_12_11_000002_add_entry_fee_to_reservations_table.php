<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 入店のときに受け取る料金（円）を記録する列を足す（ミニゲームは1組100円）。
 * 入店した（プレイ中になった）ときに、そのときの金額を入れる。料金のないゲームは NULL。
 * あとで料金の設定を変えても、過去の記録が変わらないように、金額そのものを残す。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->unsignedInteger('entry_fee')->nullable()->after('checked_in_at');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('entry_fee');
        });
    }
};
