<?php

namespace App\Modules\FatCattle\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M59.01 A lot of animals fattened together. Generated with hisab:crud, changed by hand (batch 36). */
class FatLot extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fat_lots';

    protected $fillable = ['name', 'starts_on', 'sell_on', 'note'];

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'sell_on' => 'date:Y-m-d'];
    }

    public function animals(): HasMany
    {
        return $this->hasMany(FatAnimal::class)->withoutGlobalScope('business');
    }

    /** Text search over name. Bangla and English text both match. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        return $term === '' ? $query : $query->whereRaw('lower("name") like ?', ['%'.addcslashes(mb_strtolower($term), '%_\\').'%']);
    }

    public function auditType(): string
    {
        return 'fat_lot';
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
