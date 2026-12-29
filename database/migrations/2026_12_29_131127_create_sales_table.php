<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabela única de vendas. "Hoje" e "Histórico" são filtros sobre ela (R-11), em vez das
 * tabelas day_items/history_items do app antigo, que copiavam linhas entre si.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            // TID é o identificador da transação na Cielo. UNIQUE garante, no próprio banco,
            // que a mesma venda nunca entra duas vezes (R-20).
            $table->string('tid', 64)->unique();
            $table->date('sale_date')->index();
            $table->time('sale_time')->nullable();
            $table->string('payment_method', 100)->nullable();
            $table->unsignedSmallInteger('installments')->nullable();
            $table->string('card_brand', 50)->nullable();
            // numeric(12,2): exato para dinheiro (float teria erros de arredondamento).
            $table->decimal('gross_amount', 12, 2);
            $table->foreignId('import_id')->constrained()->restrictOnDelete();

            // Conferência (R-30). Os quatro campos ficam todos preenchidos ou todos vazios.
            $table->timestampTz('reconciled_at')->nullable();
            $table->foreignId('reconciled_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reconciled_by_name')->nullable();   // nome exibido (R-36)
            $table->string('reconciled_shift', 20)->nullable(); // trava e totais (R-31)

            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                ALTER TABLE sales ADD CONSTRAINT sales_reconciliation_consistent CHECK (
                    (reconciled_at IS NULL AND reconciled_by_name IS NULL AND reconciled_shift IS NULL)
                    OR (reconciled_at IS NOT NULL AND reconciled_by_name IS NOT NULL AND reconciled_shift IS NOT NULL)
                )
                SQL);
            DB::statement(<<<'SQL'
                ALTER TABLE sales ADD CONSTRAINT sales_reconciled_shift_valid
                    CHECK (reconciled_shift IN ('Faturamento', 'Recepção', 'Admin'))
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
