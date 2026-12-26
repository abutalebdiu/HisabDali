<?php

namespace App\Modules\FarmerCredits\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M60.02 The collection day of a batch was moved, or followed from the day it was sold. Never changed afterwards. Added by hand (batch 36). */
class FarmerBatchDay extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'farmer_batch_days';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['old_on' => 'date:Y-m-d', 'new_on' => 'date:Y-m-d'];
    }
}
