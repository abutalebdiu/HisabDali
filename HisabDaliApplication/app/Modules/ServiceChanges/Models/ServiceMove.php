<?php

namespace App\Modules\ServiceChanges\Models;

use App\Modules\ServiceBookings\Models\ServiceBooking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.08 One question for another time, or one change made at once. Written only by App\Modules\ServiceChanges\Support\Moves. Added by hand (batch 23). */
class ServiceMove extends Model
{
    use HasUuids;

    public const BUYER = 'buyer';

    public const PROVIDER = 'provider';

    public const WAITING = 'waiting';

    /** The time changed. */
    public const AGREED = 'agreed';

    public const REFUSED = 'refused';

    public const LATE = 'late';

    public const TAKEN_BACK = 'taken_back';

    /** The booking was cancelled, called off or begun meanwhile. */
    public const DROPPED = 'dropped';

    protected $table = 'service_moves';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_day' => 'date:Y-m-d', 'to_day' => 'date:Y-m-d', 'asked_at' => 'datetime', 'answer_by' => 'datetime', 'answered_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }

    /** Still a question: not answered, its time not over, and the booking still stands where it was asked. What waits holds its new slot. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('service_moves.state', self::WAITING)->where('service_moves.answer_by', '>', now())
            ->whereHas('booking', fn (Builder $b) => $b->where('service_bookings.state', ServiceBooking::CONFIRMED)->whereColumn('service_bookings.service_provider_id', 'service_moves.service_provider_id')
                ->whereColumn('service_bookings.day', 'service_moves.from_day')->whereColumn('service_bookings.slot', 'service_moves.from_slot'));
    }

    /** Slots held by new times that wait for a yes, for Availability. @param list<string> $providerIds @return array<string, int> "provider|Y-m-d|slot" => how many */
    public static function held(array $providerIds, string $from, string $to): array
    {
        $out = [];

        foreach (self::query()->open()->whereIn('service_provider_id', $providerIds)->whereBetween('to_day', [$from, $to])->toBase()->get(['service_provider_id', 'to_day', 'to_slot']) as $row) {
            $key = $row->service_provider_id.'|'.substr((string) $row->to_day, 0, 10).'|'.$row->to_slot;
            $out[$key] = ($out[$key] ?? 0) + 1;
        }

        return $out;
    }

    public function isWaiting(): bool
    {
        return $this->state === self::WAITING;
    }
}
