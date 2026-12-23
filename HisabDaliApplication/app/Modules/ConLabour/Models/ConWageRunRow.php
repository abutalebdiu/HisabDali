<?php

namespace App\Modules\ConLabour\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Labour\Models\WagePayment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M45.03 One person of a payment to many; the money is the wage payment. Added by hand (batch 28). */
class ConWageRunRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'con_wage_run_rows';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(WagePayment::class, 'wage_payment_id')->withoutGlobalScope('business');
    }
}
