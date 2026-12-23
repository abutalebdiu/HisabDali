<?php

namespace App\Modules\SalonServices\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * M42.01 A service of a salon: what is kept next to an Item of type service.
 *
 * name_bn, name_en, price_paisa and active are NOT columns of this table:
 * they are the item's name, name_en, sell_price and status, so a change on
 * the products page shows here too. In a query use scopeActive() or join
 * items. price_paisa is null while no price is written yet.
 *
 * Written only by App\Modules\SalonServices\Support\Services. Added by hand
 * (batch 26).
 *
 * @property-read string $name_bn
 * @property-read string|null $name_en
 * @property-read int|null $price_paisa
 * @property-read bool $active
 */
class SalonService extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'salon_services';

    protected $guarded = ['*'];

    protected $with = ['item'];

    protected $attributes = ['for_whom' => 'all', 'price_from' => false, 'is_package' => false, 'sort' => 0];

    protected function casts(): array
    {
        return ['minutes' => 'integer', 'price_from' => 'boolean', 'is_package' => 'boolean', 'sort' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    /** Services a package is made of. */
    public function parts(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'salon_service_parts', 'package_id', 'service_id')->withoutGlobalScope('business')
            ->withPivot('sort')->orderBy('salon_service_parts.sort');
    }

    /** Packages this service is in. */
    public function packages(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'salon_service_parts', 'service_id', 'package_id')->withoutGlobalScope('business');
    }

    /** Still offered: the item behind it is not archived. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('salon_services.item_id', Item::query()->withoutGlobalScope('business')->where('status', Item::ACTIVE)->select('id'));
    }

    public function getNameBnAttribute(): string
    {
        return (string) $this->item?->name;
    }

    public function getNameEnAttribute(): ?string
    {
        return $this->item?->name_en;
    }

    public function getPricePaisaAttribute(): ?int
    {
        $price = $this->item?->sell_price;

        return $price === null ? null : (int) round((float) $price * 100);
    }

    public function getActiveAttribute(): bool
    {
        return $this->item !== null && ! $this->item->isArchived();
    }

    /** Name in the page language (or the one given). */
    public function label(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'en' && filled($this->name_en) ? (string) $this->name_en : $this->name_bn;
    }

    /** "৳২০০", "৳৫০০ থেকে" or "দাম লেখা নেই". */
    public function priceText(): string
    {
        if ($this->price_paisa === null) {
            return (string) __('salon_services.no_price');
        }

        $sum = \App\Modules\Ledger\Support\Money::show($this->price_paisa);

        return $this->price_from ? (string) __('salon_services.from_price', ['price' => $sum]) : $sum;
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('salon_services.kinds.'.$this->kind, [], $locale);
    }

    public function forWhomLabel(?string $locale = null): string
    {
        return (string) __('salon_services.for_whom.'.$this->for_whom, [], $locale);
    }

    /** "২০ মিনিট", "১ ঘণ্টা ৩০ মিনিট". */
    public function minutesText(): string
    {
        return self::minutesShow((int) $this->minutes);
    }

    public static function minutesShow(int $minutes): string
    {
        [$h, $m] = [intdiv($minutes, 60), $minutes % 60];

        return trim(($h > 0 ? __('salon_services.hours_short', ['n' => Display::number($h)]).' ' : '').($m > 0 || $h === 0 ? __('salon_services.minutes_short', ['n' => Display::number($m)]) : ''));
    }

    public function auditType(): string
    {
        return 'salon_service';
    }

    public function auditLabel(): string
    {
        return $this->name_bn;
    }
}
