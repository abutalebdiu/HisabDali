<?php

namespace App\Modules\ServiceCatalog\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M81.01 A kind of service (AC, plumbing, cleaning …); its slug is the key of the one category list. Added by hand (batch 22). */
class ServiceCategory extends Model
{
    use HasUuids;

    protected $table = 'service_categories';

    protected $fillable = ['slug', 'icon', 'name_bn', 'name_en', 'warranty_days', 'min_paisa', 'max_paisa', 'visit_max_paisa', 'is_active', 'position'];

    protected $attributes = ['is_active' => true, 'position' => 0];

    protected function casts(): array
    {
        return ['warranty_days' => 'integer', 'min_paisa' => 'integer', 'max_paisa' => 'integer', 'visit_max_paisa' => 'integer', 'is_active' => 'boolean', 'position' => 'integer'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ServiceItem::class)->orderBy('position')->orderBy('name_en');
    }

    /** Kinds for a select, those that are off marked: id => name. @return array<string, string> */
    public static function options(): array
    {
        return self::query()->orderBy('position')->orderBy('name_en')->get()
            ->mapWithKeys(fn (self $c) => [(string) $c->getKey() => trim($c->icon.' '.$c->label()).($c->is_active ? '' : ' ('.__('service_catalog.off').')')])->all();
    }

    /** Text search over both names and the code. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $term === '' ? $query : $query->where(fn (Builder $q) => $q->whereRaw('lower(name_bn) like ?', [$like])->orWhereRaw('lower(name_en) like ?', [$like])->orWhere('slug', 'like', $like));
    }

    public function label(?string $locale = null): string
    {
        return (string) (($locale ?? app()->getLocale()) === 'en' ? $this->name_en : $this->name_bn);
    }

    public function auditLabel(): string
    {
        return (string) $this->name_bn;
    }
}
