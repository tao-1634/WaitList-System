<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            // 整理番号。期間中リセットしない連番。
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('game_type', 20);          // darts / billiards
            $table->unsignedTinyInteger('party_size'); // 予約人数
            $table->string('status', 20);              // App\Enums\ReservationStatus

            /*
             * 同時実行されても壊れないようにするための「枠」の列。
             * UNIQUE制約は NULL どうしの重複を許すので、
             *   - 終わっていない予約のときだけ user_id を入れる → 1アカウント1予約
             *   - calling のときだけ game_type を入れる        → ゲームごとに calling は1組
             * というルールを、DBそのものに守らせることができる。
             * 値の出し入れは Reservation::applyStatus() が行う。
             */
            $table->unsignedBigInteger('active_user_id')->nullable()->unique();
            $table->string('calling_game', 20)->nullable()->unique();

            $table->dateTime('called_at')->nullable();      // 呼出日時（30分ルールの基準）
            $table->dateTime('checked_in_at')->nullable();  // 入店日時
            $table->dateTime('checked_out_at')->nullable(); // 退店日時
            $table->dateTime('cancelled_at')->nullable();   // キャンセル・不在になった日時
            $table->timestamps();                           // created_at が予約発行日時

            // 「このゲームの待ち行列を番号順に」という検索を速くする
            $table->index(['game_type', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
