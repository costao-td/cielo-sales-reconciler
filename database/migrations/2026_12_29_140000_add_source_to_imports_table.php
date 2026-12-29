<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prepara as importações para integrações: guarda a origem do lote e deixa o turno
 * opcional, porque uma busca automática (ex.: API da Cielo) não tem pessoa nem turno.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->string('source', 20)->default('planilha')->after('id');
            $table->string('shift', 20)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->dropColumn('source');
            $table->string('shift', 20)->nullable(false)->change();
        });
    }
};
