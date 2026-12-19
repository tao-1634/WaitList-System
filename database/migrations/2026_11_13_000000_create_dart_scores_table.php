<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ダーツのスコア（1回のプレイにつき1行）
        Schema::create('dart_scores', function (Blueprint $table) {
            $table->id();
            // プレイした人
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // 入力したスタッフ（あとで「誰が入力したか」を追えるように）
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();

            $table->unsignedSmallInteger('game');             // 301 / 501（スタートの点数）
            $table->unsignedSmallInteger('darts_thrown');     // 投げた総ダーツ本数
            $table->unsignedSmallInteger('remaining_points'); // 残りの点数（上がりなら 0）

            // 下の2つは、上の3つから計算できる値。
            // ランキングの並べ替えに使うので、保存するときに計算して入れておく（DartScore モデル）。
            $table->unsignedSmallInteger('points_scored');    // 獲得した合計点数 = game - remaining_points
            $table->decimal('ppd', 7, 4);                     // PPD = points_scored / darts_thrown

            $table->timestamps();

            // 「PPDの高い順」に速く並べるため
            $table->index(['ppd', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dart_scores');
    }
};
