<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Login do AD (sAMAccountName). Nulo só em quem foi criado antes do login pelo AD.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 64)->nullable();
        });

        // O PostgreSQL diferencia maiúsculas: a unicidade vale para lower(username).
        DB::statement('CREATE UNIQUE INDEX users_username_lower_unique ON users (lower(username))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX users_username_lower_unique');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('username');
        });
    }
};
