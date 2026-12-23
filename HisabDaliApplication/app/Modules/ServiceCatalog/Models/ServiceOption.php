<?php

namespace App\Modules\ServiceCatalog\Models;

use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceProviders\Models\ServicePrice;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.01 What the price of a service depends on ("1 to 1.5 ton", "2 ton"); a service that is quoted needs none. Added by hand (batch 22). */
class ServiceOption extends Model
{
    use HasUuids;

    protected $table = 'service_options';

    protected $fillable = ['service_item_id', 'name_bn', 'name_en', 'min_paisa', 'max_paisa', 'suggest_paisa', 'goods_list', 'is_active', 'position'];

    protected $attributes = ['is_active' => true, 'position' => 0];

    protected function casts(): array
    {
        return ['min_paisa' => 'integer', 'max_paisa' => 'integer', 'suggest_paisa' => 'integer', 'goods_list' => 'boolean', 'is_active' => 'boolean', 'position' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ServiceItem::class, 'service_item_id');
    }

    public function label(?string $locale = null): string
    {
        return (string) (($locale ?? app()->getLocale()) === 'en' ? $this->name_en : $this->name_bn);
    }

    /** A provider has a price for it, or it was booked: it can be switched off, not deleted. */
    public function isUsed(): bool
    {
        return ServicePrice::query()->where('service_option_id', $this->getKey())->exists() || ServiceBooking::query()->where('service_option_id', $this->getKey())->exists();
    }

    /** @return array{bn: string, en: string} */
    public function names(): array
    {
        return ['bn' => (string) $this->name_bn, 'en' => (string) $this->name_en];
    }

    public function auditLabel(): string
    {
        return (string) $this->name_bn;
    }
}
