<?php

namespace App\Modules\HotelGuests\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\HotelRooms\Models\HotelRoom;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\Parties\Models\Party;
use App\Support\Security\EncryptsSensitive;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * M69.03 One guest in the guest book. data (name, from, to, relation,
 * country) is encrypted in the table; the name of the one who booked is read
 * from the party. There is no mobile here, and no number of a paper. Written
 * by Support\Guests only. Added by hand (batch 41).
 */
class HotelGuest extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    public const AGES = ['adult', 'child'];

    public const WHY = ['travel', 'work', 'treatment', 'family', 'other'];

    /** Papers a desk may look at. */
    public const PAPERS = ['nid', 'passport', 'birth', 'licence', 'other'];

    /** What stands encrypted. */
    public const WORDS = ['name', 'from', 'to', 'relation', 'country'];

    protected $table = 'hotel_guests';

    protected $guarded = ['*'];

    protected $hidden = ['data'];

    protected function casts(): array
    {
        return ['is_first' => 'boolean', 'foreign' => 'boolean', 'seen_same' => 'boolean', 'signed' => 'boolean', 'in_at' => 'immutable_datetime', 'out_at' => 'immutable_datetime', 'form_d_on' => 'date:Y-m-d', 'form_d_told_at' => 'immutable_datetime'];
    }

    public function stay(): BelongsTo
    {
        return $this->belongsTo(HotelStay::class, 'stay_id')->withoutGlobalScope('business');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(HotelRoom::class, 'room_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function paper(): HasOne
    {
        return $this->hasOne(HotelGuestPaper::class, 'guest_id')->withoutGlobalScope('business');
    }

    /** @return array{name: ?string, from: ?string, to: ?string, relation: ?string, country: ?string} */
    public function words(): array
    {
        $all = array_intersect_key((array) json_decode((string) $this->data, true), array_flip(self::WORDS)) + array_fill_keys(self::WORDS, null);
        $this->party_id !== null && $all['name'] = (string) $this->party?->name;

        return $all;
    }

    public function name(): string
    {
        return (string) $this->words()['name'];
    }

    /** When the guest left: alone before the others, or with the check-out. */
    public function leftAt(): ?CarbonInterface
    {
        return $this->out_at ?? $this->stay?->checked_out_at;
    }

    /** Form D of a foreign guest who came is not marked as sent. */
    public function formWaits(): bool
    {
        return $this->foreign && $this->in_at !== null && $this->form_d_on === null;
    }

    public function auditType(): string
    {
        return 'hotel_guest';
    }

    /** Never who. */
    public function auditLabel(): string
    {
        return (string) __('hotel_guests.title', [], 'bn');
    }
}
