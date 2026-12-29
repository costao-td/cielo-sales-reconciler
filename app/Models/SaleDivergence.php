<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Campo que veio diferente numa reimportação (R-20a).
 *
 * @property int $id
 * @property int $sale_id
 * @property int $import_id
 * @property string $field
 * @property string|null $stored_value
 * @property string|null $incoming_value
 */
#[Fillable(['sale_id', 'import_id', 'field', 'stored_value', 'incoming_value'])]
class SaleDivergence extends Model
{
    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<Import, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }
}
