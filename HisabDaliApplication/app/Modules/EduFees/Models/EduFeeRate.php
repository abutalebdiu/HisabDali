<?php

namespace App\Modules\EduFees\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M73.02 What a fee costs from a month on, for every class or for one. Written by Support\Heads only. Added by hand (batch 43). */
class EduFeeRate extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'edu_fee_rates';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'starts_on' => 'date:Y-m-d'];
    }
}
