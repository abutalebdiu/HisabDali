<?php

namespace App\Modules\RentalHandovers\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M39.02 A private picture of a vehicle as it was given or came back. Written only by HandoverPhotos. Added by hand (batch 24). */
class RentalHandoverPhoto extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const UPDATED_AT = null;

    /** Sides to take a picture of, in the order of the form; "other" takes several. */
    public const PLACES = ['front', 'back', 'left', 'right', 'inside', 'meter', 'other'];

    protected $guarded = ['*'];

    protected $hidden = ['path', 'thumb_path'];

    public function handover(): BelongsTo
    {
        return $this->belongsTo(RentalHandover::class, 'rental_handover_id')->withoutGlobalScope('business');
    }
}
