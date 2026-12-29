<?php

namespace App\Modules\HotelGuests\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M69.03 The identity paper of one guest: kept only while the gate of
 * /admin/hotel_papers is open, read only with service.hotel.guest.paper, and
 * gone some days after leaving. Number and data are encrypted in the table,
 * pictures are encrypted files. Written by Support\GuestPapers only. Added
 * by hand (batch 41).
 */
class HotelGuestPaper extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    /** Kind of picture => column with its path. */
    public const PICTURES = ['front' => 'front_path', 'back' => 'back_path'];

    protected $table = 'hotel_guest_papers';

    protected $guarded = ['*'];

    protected $hidden = ['number', 'data', 'number_last4', 'front_path', 'back_path'];

    protected function casts(): array
    {
        return ['keep_days' => 'integer'];
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(HotelGuest::class, 'guest_id')->withoutGlobalScope('business');
    }

    /** @return array{valid_until: ?string, visa: ?string} */
    public function words(): array
    {
        return array_intersect_key((array) json_decode((string) $this->data, true), ['valid_until' => 1, 'visa' => 1]) + ['valid_until' => null, 'visa' => null];
    }

    public function has(string $picture): bool
    {
        return filled($this->getAttribute(self::PICTURES[$picture]));
    }

    public function auditType(): string
    {
        return 'hotel_guest_paper';
    }

    /** Never whose. */
    public function auditLabel(): string
    {
        return (string) __('hotel_papers.paper.title', [], 'bn');
    }
}
