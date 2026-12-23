<?php

namespace App\Modules\MarketPrices\Models;

use App\Models\Crop;
use App\Models\CropVariety;
use App\Modules\MarketPrices\Support\PriceUnits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M29.01 What is priced: a crop (with or without a variety), or an animal, fish, egg, milk or other product. Kept at /admin/price_subjects. Added by hand (batch 25). */
class PriceSubject extends Model
{
    use HasUuids;

    public const KINDS = ['crop', 'animal', 'fish', 'egg', 'milk', 'other'];

    protected $table = 'price_subjects';

    protected $fillable = ['key', 'sort_of', 'crop_id', 'crop_variety_id', 'name_bn', 'name_en', 'unit', 'grades', 'is_active', 'position'];

    protected $attributes = ['sort_of' => 'crop', 'unit' => 'kg', 'is_active' => true, 'position' => 0];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'position' => 'integer'];
    }

    public function crop(): BelongsTo
    {
        return $this->belongsTo(Crop::class);
    }

    public function variety(): BelongsTo
    {
        return $this->belongsTo(CropVariety::class, 'crop_variety_id');
    }

    /** Those shown to people, in the order of the list. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('price_subjects.is_active', true)->orderBy('position')->orderBy('name_bn');
    }

    /** Text search over the names, the code and the names of its crop. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        $match = fn (Builder $q) => $q->whereRaw('lower(name_bn) like ?', [$like])->orWhereRaw('lower(name_en) like ?', [$like])->orWhereRaw('lower("key") like ?', [$like]);

        return $query->where(fn (Builder $q) => $match($q)->orWhereHas('crop', fn (Builder $c) => $c->where($match)));
    }

    public function label(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'en' ? $this->name_en : $this->name_bn;
    }

    public function auditLabel(): string
    {
        return $this->name_bn;
    }

    /** Units its price can be shown in: ['kg', 'maund'], ['piece', 'hali', 'hundred'] or ['litre']. @return list<string> */
    public function units(): array
    {
        return PriceUnits::family($this->unit);
    }

    /** The usual grade first. @return list<string> */
    public function gradeWords(): array
    {
        return array_values(array_unique(array_filter(array_map(trim(...), preg_split('/\R/u', (string) $this->grades) ?: []))));
    }
}
