<?php

namespace App\Modules\SiteDeliveries\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Challans\Models\Challan;
use App\Modules\Parties\Models\Party;
use App\Modules\SiteCredits\Models\CustomerSite;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M64.03 One vehicle with goods to a site, beside its challan (M12.09). Written only by Deliveries. Added by hand (batch 38). */
class SiteDelivery extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PLANNED = 'planned';

    public const ON_WAY = 'on_way';

    public const ARRIVED = 'arrived';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::PLANNED, self::ON_WAY, self::ARRIVED, self::CANCELLED];

    public const VEHICLES = ['truck', 'pickup', 'van', 'trolley', 'other'];

    /** Who bears the hire: the shop, the customer on a bill of the shop, or the customer pays the driver himself. */
    public const BEARERS = ['shop', 'bill', 'customer'];

    protected $table = 'site_deliveries';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::PLANNED, 'source' => 'store', 'hire_paisa' => 0, 'charge_paisa' => 0];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'hire_paisa' => 'integer', 'charge_paisa' => 'integer', 'left_at' => 'datetime', 'arrived_at' => 'datetime'];
    }

    public function challan(): BelongsTo
    {
        return $this->belongsTo(Challan::class)->withoutGlobalScope('business');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(CustomerSite::class, 'customer_site_id')->withoutGlobalScope('business');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'sale_voucher_id')->withoutGlobalScope('business');
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'purchase_voucher_id')->withoutGlobalScope('business');
    }

    public function hireVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'hire_voucher_id')->withoutGlobalScope('business');
    }

    public function hireSale(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'hire_sale_id')->withoutGlobalScope('business');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'driver_party_id')->withoutGlobalScope('business');
    }

    public function isStraight(): bool
    {
        return $this->source === 'straight';
    }

    /** Not there yet and not called off. */
    public function isRunning(): bool
    {
        return in_array($this->state, [self::PLANNED, self::ON_WAY], true);
    }

    public function driverLabel(): string
    {
        return (string) ($this->driver?->name ?? $this->driver_name);
    }

    /** "ট্রাক · ঢাকা মেট্রো ট ১১-০০০০"; "" when not told. */
    public function vehicleLabel(): string
    {
        return implode(' · ', array_filter([$this->vehicle === null ? '' : (string) __('site_deliveries.vehicles.'.$this->vehicle), (string) $this->vehicle_number]));
    }

    public function auditType(): string
    {
        return 'site_delivery';
    }

    public function auditLabel(): string
    {
        return (string) $this->challan?->number;
    }
}
