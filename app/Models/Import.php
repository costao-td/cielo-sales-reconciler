<?php

namespace App\Models;

use App\Enums\ImportSource;
use App\Enums\Shift;
use Database\Factories\ImportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Um lote importado (planilha ou integração) e o resumo da mesclagem (R-24, R-25).
 *
 * @property int $id
 * @property ImportSource $source
 * @property int|null $user_id
 * @property string $user_name
 * @property Shift|null $shift null em importações automáticas
 * @property string $filename
 * @property int $added
 * @property int $preserved_done
 * @property int $preserved_pending
 * @property int $duplicates_in_file
 * @property int $ignored_count
 * @property int $invalid_count
 * @property int $divergent_count
 */
#[Fillable([
    'source', 'user_id', 'user_name', 'shift', 'filename', 'added', 'preserved_done', 'preserved_pending',
    'duplicates_in_file', 'ignored_count', 'invalid_count', 'divergent_count',
])]
class Import extends Model
{
    /** @use HasFactory<ImportFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'source' => ImportSource::class,
            'shift' => Shift::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /** @return HasMany<SaleDivergence, $this> */
    public function divergences(): HasMany
    {
        return $this->hasMany(SaleDivergence::class);
    }
}
