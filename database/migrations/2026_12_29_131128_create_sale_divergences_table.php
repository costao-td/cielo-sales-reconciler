<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campo que chegou diferente numa reimportação. O valor gravado não muda; o app
 * só avisa (R-20a).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_divergences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('import_id')->constrained()->cascadeOnDelete();
            $table->string('field', 30);
            $table->string('stored_value')->nullable();
            $table->string('incoming_value')->nullable();
            $table->timestampsTz();

            $table->index(['sale_id', 'field']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_divergences');
    }
};
