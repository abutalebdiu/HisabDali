<?php

namespace App\Modules\ServiceWarranty\Models;

use App\Modules\Complaints\Models\Complaint;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M81.13 The things of a house move or of a costly device, agreed by the buyer and one provider before the work. Written only by App\Modules\ServiceWarranty\Support\Goods. Added by hand (batch 24). */
class GoodsList extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const AGREED = 'agreed';

    protected $table = 'service_goods_lists';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::DRAFT, 'version' => 1];

    protected function casts(): array
    {
        return ['version' => 'integer', 'start_code' => 'boolean', 'buyer_agreed_at' => 'datetime', 'provider_agreed_at' => 'datetime', 'agreed_at' => 'datetime', 'started_at' => 'datetime', 'checked_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class, 'complaint_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(GoodsLine::class, 'service_goods_list_id')->orderBy('position')->orderBy('id');
    }

    public function isAgreed(): bool
    {
        return $this->state === self::AGREED;
    }
}
