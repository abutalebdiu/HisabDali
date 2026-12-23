<?php

namespace App\Modules\SalonBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\SalonPackages\Models\SalonPackage;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.03 One line of a salon bill. price_paisa is for one, before anything is taken off; discount_paisa holds the card's part (card_paisa), its own discount and its part of the bill's; net_paisa is what is left as income, without VAT (commission is worked out on it); vat_paisa is its VAT. A use of a package has package_id and its worth as the price. Written only by Bills. Added by hand (batch 26). */
class SalonBillLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const SERVICE = 'service';

    public const GOODS = 'goods';

    protected $table = 'salon_bill_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'price_paisa' => 'integer', 'discount_paisa' => 'integer', 'card_paisa' => 'integer', 'net_paisa' => 'integer', 'vat_paisa' => 'integer'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(SalonBill::class, 'salon_bill_id')->withoutGlobalScope('business');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(SalonService::class, 'service_id')->withoutGlobalScope('business');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(SalonStaff::class, 'staff_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(SalonPackage::class, 'package_id')->withoutGlobalScope('business');
    }

    public function isService(): bool
    {
        return $this->kind === self::SERVICE;
    }
}
