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

    protected $fillable = ['slug', 'icon', 'name_bn', 'name_en', 'warranty_days', 'min_paisa', 'max_paisa', 'visit_max_paisa', 'commission_bp', 'police_required', 'goods_list', 'is_active', 'position'];

    protected $attributes = ['is_active' => true, 'goods_list' => false, 'position' => 0];

    protected function casts(): array
    {
        return ['warranty_days' => 'integer', 'min_paisa' => 'integer', 'max_paisa' => 'integer', 'visit_max_paisa' => 'integer', 'commission_bp' => 'integer', 'police_required' => 'boolean', 'goods_list' => 'boolean', 'is_active' => 'boolean', 'position' => 'integer'];
    }

    /** M81.10: when this kind needs a police clearance from now on, those who work already get some time. */
    protected static function booted(): void
    {
        static::updated(fn (self $c) => $c->wasChanged('police_required') && \App\Modules\ServiceProviders\Support\ProviderChecks::kindTightened($c, $c->getOriginal('police_required')));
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

    /** Police clearance for this kind, in words: as the settings, optional or required (M81.14). */
    public function policeLabel(): string
    {
        return (string) ($this->police_required === null ? __('service_catalog.like_settings') : __('service_categories.options.police_rule.'.($this->police_required ? 'required' : 'optional')));
    }

    public function auditLabel(): string
    {
        return (string) $this->name_bn;
    }
}
