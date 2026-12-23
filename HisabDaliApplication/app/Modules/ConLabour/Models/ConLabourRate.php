<?php

namespace App\Modules\ConLabour\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M45.03 What a gang leader asks a day for each trade, or a worker for an hour of overtime (kind overtime). Written only by Support\Rates. Added by hand (batch 28). */
class ConLabourRate extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'con_labour_rates';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['rate_paisa' => 'integer'];
    }
}
