<?php

namespace App\Modules\SalonCommission\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.04 One line of a bill in the commission of a closed month. Written only by Support\Months. Added by hand (batch 26). */
class CommissionLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'salon_commission_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'goods' => 'boolean', 'qty' => 'decimal:3', 'net_paisa' => 'integer', 'rules' => 'array', 'amount_paisa' => 'integer'];
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(CommissionSheet::class, 'sheet_id')->withoutGlobalScope('business');
    }
}
