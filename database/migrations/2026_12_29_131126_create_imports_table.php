<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Log de cada planilha importada e o resumo da mesclagem (R-24, R-25).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Cópia do nome: o histórico continua legível mesmo se o usuário for removido.
            $table->string('user_name');
            $table->string('shift', 20);
            $table->string('filename', 200);
            $table->unsignedInteger('added')->default(0);
            $table->unsignedInteger('preserved_done')->default(0);
            $table->unsignedInteger('preserved_pending')->default(0);
            $table->unsignedInteger('duplicates_in_file')->default(0);
            $table->unsignedInteger('ignored_count')->default(0);
            $table->unsignedInteger('invalid_count')->default(0);
            $table->unsignedInteger('divergent_count')->default(0);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('imports');
    }
};
