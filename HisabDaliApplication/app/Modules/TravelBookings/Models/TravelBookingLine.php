<?php

namespace App\Modules\TravelBookings\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Travellers\Models\Traveller;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M44.03 One person of a booking, with the price as it was agreed. Written only by Support\Bookings. Added by hand (batch 27). */
class TravelBookingLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const IN = 'in';

    public const OUT = 'out';

    protected $table = 'travel_booking_lines';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::IN, 'takes_seat' => true, 'for_whom' => 'adult', 'sort' => 0];

    protected function casts(): array
    {
        return ['takes_seat' => 'boolean', 'price_paisa' => 'integer', 'sort' => 'integer'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(TravelBooking::class, 'booking_id')->withoutGlobalScope('business');
    }

    public function traveller(): BelongsTo
    {
        return $this->belongsTo(Traveller::class)->withoutGlobalScope('business');
    }

    /** The name as it is known now; null = to be named later. */
    public function who(): ?string
    {
        return $this->traveller?->displayName() ?? $this->name;
    }

    /** "৪ জনের রুম, বড়" */
    public function priceLabel(?string $locale = null): string
    {
        $text = ($this->price_name ? $this->price_name.', ' : '').__('travel_packages.for_whom.'.$this->for_whom, [], $locale);

        return $this->takes_seat ? $text : $text.' '.__('travel_packages.no_seat', [], $locale);
    }
}
