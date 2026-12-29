<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Quem pode importar planilhas e marcar/desmarcar vendas.
 */
class SalePolicy
{
    /** Importar planilha: qualquer perfil que escreve (R-33). */
    public function import(User $user): Response
    {
        return $user->role->canWrite()
            ? Response::allow()
            : Response::deny('Seu perfil é somente leitura.');
    }

    /** Marcar como lançada (R-30, R-33). */
    public function reconcile(User $user, Sale $sale): Response
    {
        return $user->role->canWrite()
            ? Response::allow()
            : Response::deny('Seu perfil é somente leitura.');
    }

    /**
     * Desmarcar: só o mesmo turno que lançou ou Admin (R-31).
     * Venda lançada por Admin fica com turno "Admin", então só Admin desmarca (R-35).
     */
    public function unreconcile(User $user, Sale $sale): Response
    {
        if (! $user->role->canWrite()) {
            return Response::deny('Seu perfil é somente leitura.');
        }

        if ($user->role === Role::Admin || $sale->reconciled_shift === $user->role->shift()) {
            return Response::allow();
        }

        $owner = $sale->reconciled_shift?->value;

        return Response::deny("Esta venda foi lançada pelo turno {$owner}. Somente {$owner} ou Admin podem desmarcar.");
    }
}
