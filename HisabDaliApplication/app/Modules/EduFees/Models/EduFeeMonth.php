<?php

namespace App\Modules\EduFees\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M73.02 A month whose fees were set for everybody. Written by Support\Charges only. Added by hand (batch 43). */
class EduFeeMonth extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'edu_fee_months';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d', 'ran_at' => 'datetime', 'made' => 'integer'];
    }

    public function runner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ran_by');
    }
}
