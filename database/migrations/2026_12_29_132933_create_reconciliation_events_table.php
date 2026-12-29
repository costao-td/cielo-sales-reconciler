<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Auditoria: cada vez que alguém marca ou desmarca uma venda (R-67).
 * Só recebe inserções; nada aqui é alterado depois.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name');
            $table->string('shift', 20);
            $table->string('action', 20); // reconciled | unreconciled
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['sale_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_events');
    }
};
