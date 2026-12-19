<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * 同行者（代表者といっしょに来た人）を、整理券に結びつける。
 *
 *   - reservations.invite_token … 同行者用QRコードの中身。推測できないランダムな文字列。
 *                                 このQRを読んだ人だけが、その整理券の同行者になれる。
 *   - reservation_companions    … どの整理券に、だれが同行者として参加しているか（多対多の中間テーブル）。
 *
 * 同行者は、組の整理券が終わっていないあいだ（順番待ち〜プレイ中）は、自分で整理券を取れない。
 * 組の整理券が終わったら（退店・取り消し・不在）、結びつきは記録として残るが、制限はなくなる。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->string('invite_token', 40)->nullable()->unique()->after('party_size');
        });

        // すでにある整理券にも、同行者用の文字列を入れておく
        DB::table('reservations')->whereNull('invite_token')->orderBy('id')->each(function (object $row) {
            DB::table('reservations')->where('id', $row->id)->update(['invite_token' => Str::random(40)]);
        });

        Schema::create('reservation_companions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps(); // created_at が参加した日時

            // 同じ人が、同じ整理券に2回参加することはない
            $table->unique(['reservation_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_companions');

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropUnique(['invite_token']);
        });
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('invite_token');
        });
    }
};
