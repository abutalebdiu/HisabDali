<?php

namespace App\Modules\ServiceRatings\Models;

use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceProviders\Models\Provider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.12 A job that somebody let fall: one for each asking at most; written only by App\Modules\ServiceRatings\Support\Marks. Added by hand (batch 24). */
class ServiceMark extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /** Whom it counts against. */
    public const PROVIDER = 'provider';

    public const BUYER = 'buyer';

    public const NO_SHOW = 'no_show';

    public const CALLED_OFF = 'called_off';

    public const ABSENT = 'absent';

    public const LATE_CANCEL = 'late_cancel';

    public const COUNTED = 'counted';

    public const EXCUSED = 'excused';

    public const TAKEN = 'taken';

    protected $table = 'service_marks';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['weight' => 'integer', 'denied_at' => 'datetime', 'objected_at' => 'datetime', 'decided_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'service_provider_id');
    }

    /** Somebody objected and HisabDali has not answered. */
    public function scopeAsked(Builder $query): Builder
    {
        return $query->whereNotNull('objected_at')->whereNull('decided_at');
    }

    public function counts(): bool
    {
        return $this->state === self::COUNTED;
    }

    public function kindLabel(): string
    {
        return (string) __('service_rating.marks.kinds.'.$this->kind);
    }

    /** counted, excused, taken, asked (an objection waits) or kept (HisabDali looked and it stays). */
    public function stateKey(): string
    {
        return $this->state !== self::COUNTED ? $this->state : ($this->decided_at !== null ? 'kept' : ($this->objected_at !== null ? 'asked' : 'counted'));
    }

    public function auditType(): string
    {
        return 'service_mark';
    }

    public function auditLabel(): string
    {
        return (string) $this->booking?->number;
    }
}
