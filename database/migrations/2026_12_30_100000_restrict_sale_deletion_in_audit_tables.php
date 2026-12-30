<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A auditoria (R-67) e as divergências (R-20a) não podem sumir junto com a venda.
 * Com restrict, o banco recusa apagar uma venda que tem histórico, como
 * sales.import_id já faz com as importações.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reconciliation_events', function (Blueprint $table) {
            $table->dropForeign(['sale_id']);
            $table->foreign('sale_id')->references('id')->on('sales')->restrictOnDelete();
        });

        Schema::table('sale_divergences', function (Blueprint $table) {
            $table->dropForeign(['sale_id']);
            $table->foreign('sale_id')->references('id')->on('sales')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reconciliation_events', function (Blueprint $table) {
            $table->dropForeign(['sale_id']);
            $table->foreign('sale_id')->references('id')->on('sales')->cascadeOnDelete();
        });

        Schema::table('sale_divergences', function (Blueprint $table) {
            $table->dropForeign(['sale_id']);
            $table->foreign('sale_id')->references('id')->on('sales')->cascadeOnDelete();
        });
    }
};
