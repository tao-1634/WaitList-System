<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * 初期データは入れない。
     * スタッフのアカウントは `php artisan staff:create` で作る
     * （パスワードをコードに書かないため）。
     */
    public function run(): void
    {
        //
    }
}
