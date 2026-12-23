<?php

namespace App\Modules\PressDeliveries\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\PressJobs\Models\PressJob;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M46.03 One handing over of a job, the whole or a part. Written by Support\Deliveries. Added by hand (batch 29). */
class PressDelivery extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const WAYS = ['customer', 'own', 'courier', 'other'];

    protected $table = 'press_deliveries';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['serial' => 'integer', 'given_on' => 'date:Y-m-d', 'pieces' => 'integer', 'packets' => 'integer', 'last' => 'boolean', 'cancelled_at' => 'datetime'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(PressJob::class, 'job_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "চালান ১২" */
    public function label(): string
    {
        return (string) __('press_deliveries.number', ['n' => Display::number($this->serial)]);
    }
}
