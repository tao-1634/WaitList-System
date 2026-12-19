<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ダーツの延長（1ゲームだけ。追加料金あり）を記録する列を足す。
 *
 *   - extended_at   … 延長した日時。延長していなければ NULL（延長は1回までなので、日時1つで足りる）
 *   - extension_fee … そのとき受け取る追加料金（円）。あとで料金の設定を変えても、過去の記録が変わらないように、金額そのものを残す
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dateTime('extended_at')->nullable()->after('checked_in_at');
            $table->unsignedInteger('extension_fee')->nullable()->after('extended_at');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['extended_at', 'extension_fee']);
        });
    }
};
