<?php

namespace App\Modules\ServiceCatalog\Models;

use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceProviders\Models\ServiceOffer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M81.01 One service people can book; what is in it, how long it takes, how its price is made. Added by hand (batch 22). */
class ServiceItem extends Model
{
    use HasUuids;

    /** A price for each option. */
    public const FIXED = 'fixed';

    /** A charge for coming and looking, then a quote (M81.07). */
    public const VISIT_QUOTE = 'visit_quote';

    public const HOURLY = 'hourly';

    public const PRICE_TYPES = [self::FIXED, self::VISIT_QUOTE, self::HOURLY];

    protected $table = 'service_items';

    protected $fillable = ['service_category_id', 'slug', 'icon', 'name_bn', 'name_en', 'price_type', 'minutes', 'warranty_days', 'includes_bn', 'includes_en', 'excludes_bn', 'excludes_en', 'about_bn', 'about_en', 'is_active', 'position'];

    protected $attributes = ['price_type' => self::FIXED, 'minutes' => 60, 'is_active' => true, 'position' => 0];

    protected function casts(): array
    {
        return ['minutes' => 'integer', 'warranty_days' => 'integer', 'is_active' => 'boolean', 'position' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(ServiceOption::class)->orderBy('position')->orderBy('id');
    }

    /** Text search over both names and the code. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $term === '' ? $query : $query->where(fn (Builder $q) => $q->whereRaw('lower(service_items.name_bn) like ?', [$like])->orWhereRaw('lower(service_items.name_en) like ?', [$like])->orWhere('service_items.slug', 'like', $like));
    }

    /** On, in a kind that is on. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('service_items.is_active', true)->whereHas('category', fn (Builder $q) => $q->where('is_active', true));
    }

    public function offers(): HasMany
    {
        return $this->hasMany(ServiceOffer::class);
    }

    /** A provider offers it, or it was booked: it can be switched off, not deleted. */
    public function isUsed(): bool
    {
        return $this->offers()->exists() || ServiceBooking::query()->where('service_item_id', $this->getKey())->exists();
    }

    public function isQuoted(): bool
    {
        return $this->price_type === self::VISIT_QUOTE;
    }

    public function label(?string $locale = null): string
    {
        return (string) (($locale ?? app()->getLocale()) === 'en' ? $this->name_en : $this->name_bn);
    }

    /** @return array{bn: string, en: string} */
    public function names(): array
    {
        return ['bn' => (string) $this->name_bn, 'en' => (string) $this->name_en];
    }

    /** The lines of includes, excludes or about, in the language of the page (else the other one). @return list<string> */
    public function lines(string $what, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $text = trim((string) $this->{$what.'_'.($locale === 'en' ? 'en' : 'bn')}) ?: (string) $this->{$what.'_'.($locale === 'en' ? 'bn' : 'en')};

        return array_values(array_filter(array_map(trim(...), preg_split('/\R/u', $text) ?: []), fn (string $l) => $l !== ''));
    }

    public function auditLabel(): string
    {
        return (string) $this->name_bn;
    }
}
