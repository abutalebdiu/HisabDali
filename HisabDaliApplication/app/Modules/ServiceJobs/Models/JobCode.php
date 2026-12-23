<?php

namespace App\Modules\ServiceJobs\Models;

use App\Modules\ServiceBookings\Models\ServiceBooking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.06 A code only the buyer sees, said to the provider at the door: start or finish. Written only by App\Modules\ServiceJobs\Support. Added by hand (batch 23). */
class JobCode extends Model
{
    use HasUuids;

    protected $table = 'service_job_codes';

    protected $guarded = ['*'];

    public const START = 'start';

    public const FINISH = 'finish';

    /** Never in a list, an export or an audit row. */
    protected $hidden = ['code'];

    protected function casts(): array
    {
        return ['code' => 'encrypted', 'wrong_tries' => 'integer', 'used_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }
}
