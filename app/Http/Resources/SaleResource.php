<?php

namespace App\Http\Resources;

use App\Models\Sale;
use App\Models\SaleDivergence;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Venda como a tela recebe. Lista explícita de campos: nada do banco vaza sem querer.
 *
 * @mixin Sale
 */
class SaleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $reconciled = $this->isReconciled();

        return [
            'id' => $this->id,
            'tid' => $this->tid,
            'sale_date' => $this->sale_date->format('Y-m-d'),
            'sale_time' => $this->sale_time === null ? null : substr($this->sale_time, 0, 5),
            'payment_method' => $this->payment_method,
            'installments' => $this->installments,
            'card_brand' => $this->card_brand,
            'gross_amount' => $this->gross_amount,
            'import_id' => $this->import_id,
            'reconciled_at' => $this->reconciled_at?->toIso8601String(),
            'reconciled_by_name' => $this->reconciled_by_name,
            'reconciled_shift' => $this->reconciled_shift?->value,
            // A regra de quem pode clicar fica só no servidor (SalePolicy); a tela só obedece.
            'can_toggle' => $user !== null
                && $user->can($reconciled ? 'unreconcile' : 'reconcile', $this->resource),
            'divergences' => $this->whenLoaded('divergences', fn () => $this->divergences->map(
                fn (SaleDivergence $d) => [
                    'field' => $d->field,
                    'stored' => $d->stored_value,
                    'incoming' => $d->incoming_value,
                ],
            )->values()->all(), []),
        ];
    }
}
