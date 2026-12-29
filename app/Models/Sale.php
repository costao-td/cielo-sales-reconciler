<?php

namespace App\Models;

use App\Enums\Shift;
use Carbon\CarbonImmutable;
use Database\Factories\SaleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Uma venda online da Cielo que a recepção ou o faturamento lança no PMS.
 *
 * @property int $id
 * @property string $tid
 * @property CarbonImmutable $sale_date
 * @property string|null $sale_time
 * @property string|null $payment_method
 * @property int|null $installments
 * @property string|null $card_brand
 * @property string $gross_amount
 * @property int $import_id
 * @property CarbonImmutable|null $reconciled_at
 * @property int|null $reconciled_by_id
 * @property string|null $reconciled_by_name
 * @property Shift|null $reconciled_shift
 */
#[Fillable([
    'tid', 'sale_date', 'sale_time', 'payment_method', 'installments', 'card_brand', 'gross_amount', 'import_id',
    'reconciled_at', 'reconciled_by_id', 'reconciled_by_name', 'reconciled_shift',
])]
class Sale extends Model
{
    /** @use HasFactory<SaleFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'sale_date' => 'immutable_date',
            'installments' => 'integer',
            'gross_amount' => 'decimal:2',
            'reconciled_at' => 'immutable_datetime',
            'reconciled_shift' => Shift::class,
        ];
    }

    public function isReconciled(): bool
    {
        return $this->reconciled_at !== null;
    }

    /**
     * Vendas ainda não lançadas no PMS.
     *
     * @param  Builder<Sale>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('reconciled_at');
    }

    /** Data de venda mais recente: é a data mostrada em "Hoje" (R-11). */
    public static function activeDate(): ?string
    {
        $max = static::query()->max('sale_date');

        return $max === null ? null : substr((string) $max, 0, 10);
    }

    /** @return BelongsTo<Import, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    /** @return HasMany<SaleDivergence, $this> */
    public function divergences(): HasMany
    {
        return $this->hasMany(SaleDivergence::class);
    }
}
