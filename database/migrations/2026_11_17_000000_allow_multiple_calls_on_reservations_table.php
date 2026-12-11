<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 「呼び出し中のお客様がまだ来ていなくても、次のお客様を呼び出せる」ようにするための変更。
 *
 *   - calling_game 列を消す。
 *     この列は「呼び出し中はゲームごとに1組だけ」をUNIQUE制約で守るためのものだったが、
 *     複数の組を同時に呼び出し中にできるようにしたので、不要になった。
 *   - arrived_at 列を足す。
 *     呼び出されたお客様が来店したとき、満台なら「到着済み（arrived）」にして台が空くのを待ってもらう。
 *     その到着した時刻。到着が早い順に、優先して入店させるために使う。
 *
 * すでに実行済みのマイグレーション（create_reservations_table）は書き換えず、
 * 変更は新しいファイルとして足す（書き換えると、すでにテーブルを作った人のDBに反映されないため）。
 */
return new class extends Migration
{
    public function up(): void
    {
        // 先にUNIQUE制約を外してから、列を消す（SQLiteでは、制約が付いたままの列を消せない）
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropUnique(['calling_game']);
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('calling_game');
            $table->dateTime('arrived_at')->nullable()->after('called_at'); // 到着日時（満台で待つことになった時刻）
        });
    }

    public function down(): void
    {
        // 「到着済み」という状態がなくなるので、呼び出し中に戻す
        DB::table('reservations')->where('status', 'arrived')->update(['status' => 'calling']);

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('arrived_at');
            $table->string('calling_game', 20)->nullable()->unique();
        });
    }
};
