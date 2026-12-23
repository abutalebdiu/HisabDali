<?php

namespace App\Modules\Trips\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M39.04 Which voucher is what of a trip: the freight of a load, money taken or given back, a reduction, or fares of a bus. The voucher is the truth. Written only by TripBook. Added by hand (batch 24). */
class TripEntry extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const FREIGHT = 'freight';

    public const RECEIPT = 'receipt';

    public const REFUND = 'refund';

    public const REDUCTION = 'reduction';

    public const FARE = 'fare';

    protected $table = 'trip_entries';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['tickets' => 'integer', 'fare_paisa' => 'integer'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'operation_id', 'operation_id')->withoutGlobalScope('business');
    }

    /** The load it is for ("load" itself is a method of every model). */
    public function tripLoad(): BelongsTo
    {
        return $this->belongsTo(TripLoad::class, 'load_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Not taken back. */
    public function counts(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }
}
