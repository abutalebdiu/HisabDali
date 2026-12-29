<?php

namespace App\Modules\EventBookings\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\EventPackages\Models\EventPackage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M68.01 One line of what was agreed for an event: rent of the hall, a package or something extra, with its price as it stood that day. Added by hand (batch 40). */
class EventBookingLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const HALL = 'hall';

    public const PACKAGE = 'package';

    public const EXTRA = 'extra';

    public const PER_GUEST = 'per_guest';

    public const FIXED = 'fixed';

    protected $guarded = ['*'];

    protected $attributes = ['contents' => '[]'];

    protected function casts(): array
    {
        return ['contents' => 'array', 'position' => 'integer', 'least' => 'integer', 'qty' => 'integer', 'list_paisa' => 'integer', 'rate_paisa' => 'integer', 'paisa' => 'integer'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(EventBooking::class, 'booking_id')->withoutGlobalScope('business');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(EventPackage::class, 'package_id')->withoutGlobalScope('business');
    }
}
