<?php

namespace App\Models;

use App\Enums\Shift;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de auditoria de uma marcação ou desmarcação (R-67).
 *
 * @property int $id
 * @property int $sale_id
 * @property int|null $user_id
 * @property string $user_name
 * @property Shift $shift
 * @property string $action
 */
#[Fillable(['sale_id', 'user_id', 'user_name', 'shift', 'action'])]
class ReconciliationEvent extends Model
{
    public const RECONCILED = 'reconciled';

    public const UNRECONCILED = 'unreconciled';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'shift' => Shift::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
