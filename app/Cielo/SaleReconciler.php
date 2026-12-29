<?php

namespace App\Cielo;

use App\Models\ReconciliationEvent;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Marca e desmarca vendas como lançadas no PMS (R-30).
 *
 * Cada operação trava a linha da venda (SELECT ... FOR UPDATE) até o fim da transação.
 * Assim, se duas estações clicarem na mesma venda ao mesmo tempo, a segunda espera a
 * primeira terminar e vê o estado já atualizado.
 */
final class SaleReconciler
{
    public function reconcile(Sale $sale, User $user): Sale
    {
        return DB::transaction(function () use ($sale, $user) {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            Gate::forUser($user)->authorize('reconcile', $locked);

            // Outra pessoa marcou antes: mantém quem lançou primeiro.
            if ($locked->isReconciled()) {
                return $locked;
            }

            $shift = $user->role->shift();
            $locked->update([
                'reconciled_at' => now(),           // hora do servidor, nunca do navegador
                'reconciled_by_id' => $user->id,
                'reconciled_by_name' => $user->name, // nome da pessoa, não do grupo (R-36)
                'reconciled_shift' => $shift,
            ]);
            $this->audit($locked, $user, ReconciliationEvent::RECONCILED);

            return $locked;
        });
    }

    public function unreconcile(Sale $sale, User $user): Sale
    {
        return DB::transaction(function () use ($sale, $user) {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if (! $locked->isReconciled()) {
                return $locked;
            }

            // A trava por turno é conferida com a linha já bloqueada (R-31).
            Gate::forUser($user)->authorize('unreconcile', $locked);

            $locked->update([
                'reconciled_at' => null,
                'reconciled_by_id' => null,
                'reconciled_by_name' => null,
                'reconciled_shift' => null,
            ]);
            $this->audit($locked, $user, ReconciliationEvent::UNRECONCILED);

            return $locked;
        });
    }

    private function audit(Sale $sale, User $user, string $action): void
    {
        ReconciliationEvent::query()->create([
            'sale_id' => $sale->id,
            'user_id' => $user->id,
            'user_name' => $user->name,
            'shift' => $user->role->shift(),
            'action' => $action,
        ]);
    }
}
