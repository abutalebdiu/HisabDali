<?php

namespace App\Modules\EventCosts\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\EventBookings\Models\EventBooking;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M68.04 Chairs, plates or a generator hired for an event: how many, how long, and whether they went back. Beside the expense voucher; written only by Support\Costs. Added by hand (batch 40). */
class EventHire extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['back_on' => 'date:Y-m-d', 'returned_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(EventBooking::class, 'operation_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** Rows whose cost stands. */
    public function scopeStanding(Builder $query): void
    {
        $query->whereHas('voucher', fn ($v) => $v->withoutGlobalScope('business')->where('status', Voucher::POSTED));
    }

    public function isLate(string $today): bool
    {
        return $this->returned_at === null && $this->back_on !== null && $this->back_on->toDateString() < $today;
    }

    /** "চেয়ার · ২০০টা · ২ দিন" */
    public function label(): string
    {
        return implode(' · ', array_filter([$this->what, $this->qty === null ? null : __('event_costs.hire.n', ['n' => Display::quantity($this->qty)]), $this->days === null ? null : __('event_costs.hire.days', ['n' => Display::quantity($this->days)])]));
    }
}
