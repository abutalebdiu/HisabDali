<?php

namespace App\Modules\ServiceOffices\Models;

use App\Models\User;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Models\ServiceOption;
use App\Modules\ServiceProviders\Models\Provider;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M81.16 A booking somebody of an office asked for, before any provider hears of it.
 *
 *     waiting ─approved─▶ booked (service_booking_id)
 *        ├─refused─▶ refused   ├─the one who asked─▶ taken_back   └─its time came─▶ lapsed
 *
 * Written only by Support\OfficeRequests. Added by hand (batch 48).
 */
class OfficeRequest extends Model
{
    use HasUuids;

    public const WAITING = 'waiting';

    public const BOOKED = 'booked';

    public const REFUSED = 'refused';

    public const TAKEN_BACK = 'taken_back';

    public const LAPSED = 'lapsed';

    protected $table = 'service_office_requests';

    protected $guarded = ['*'];

    protected $hidden = ['photos'];

    protected $attributes = ['state' => self::WAITING, 'photos' => '[]'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'day' => 'date:Y-m-d', 'starts_at' => 'datetime', 'estimate_paisa' => 'integer', 'visit_paisa' => 'integer', 'photos' => 'array', 'answered_at' => 'datetime'];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(ServiceOffice::class, 'service_office_id');
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(OfficePlace::class, 'service_office_place_id');
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ServiceItem::class, 'service_item_id');
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(ServiceOption::class, 'service_option_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'service_provider_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }

    public function auditType(): string
    {
        return 'service_office_request';
    }

    public function auditLabel(): string
    {
        return (string) $this->provider_name;
    }
}
