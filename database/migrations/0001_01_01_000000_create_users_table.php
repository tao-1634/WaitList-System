<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            // ログインID。個人情報を集めないため、メールアドレスは持たない。
            $table->string('nickname', 20)->unique();
            $table->string('password');
            // guest（参加者） / staff（店舗スタッフ）
            $table->string('role', 10)->default('guest');
            // 会員証QRの中身。推測できないランダムな文字列にして、なりすましを防ぐ。
            $table->char('qr_token', 40)->unique();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('sessions');
    }
};
