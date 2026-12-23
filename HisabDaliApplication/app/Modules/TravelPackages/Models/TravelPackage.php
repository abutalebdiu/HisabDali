<?php

namespace App\Modules\TravelPackages\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M44.01 An offer of a travel agency: hajj, umrah, a tour. Days of departure,
 * seats and prices are on its groups. Written by the pages of packages; never
 * deleted once it has a group, only taken out of use. Added by hand (batch 27).
 */
class TravelPackage extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['hajj', 'umrah', 'tour', 'other'];

    protected $table = 'travel_packages';

    protected $fillable = ['kind', 'name', 'days', 'nights', 'places', 'includes', 'excludes', 'description', 'terms', 'needs_passport', 'needs_visa', 'needs_vaccine', 'active', 'sort'];

    protected $attributes = ['needs_passport' => true, 'needs_visa' => true, 'needs_vaccine' => false, 'active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return ['days' => 'integer', 'nights' => 'integer', 'needs_passport' => 'boolean', 'needs_visa' => 'boolean', 'needs_vaccine' => 'boolean', 'active' => 'boolean', 'sort' => 'integer'];
    }

    public function groups(): HasMany
    {
        return $this->hasMany(TravelGroup::class, 'package_id')->withoutGlobalScope('business');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('travel_packages.active', true);
    }

    /** By name or place. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(travel_packages.name) like ?', [$like])->orWhereRaw("lower(coalesce(travel_packages.places, '')) like ?", [$like]));
    }

    public function isPilgrimage(): bool
    {
        return in_array($this->kind, ['hajj', 'umrah'], true);
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('travel_packages.kinds.'.$this->kind, [], $locale);
    }

    /** One thing on each line. @return list<string> */
    public function lines(string $field): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $this->getAttribute($field)) ?: []), fn ($l) => $l !== ''));
    }

    public function auditType(): string
    {
        return 'travel_package';
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
