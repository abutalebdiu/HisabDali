<?php

namespace App\Modules\PressOutside\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M46.05 What a bill takes for one row; "live" until the bill is taken back. Added by hand (batch 29). */
class PressOutsideBillRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'press_outside_bill_rows';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'live' => 'boolean'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(PressOutsideBill::class, 'bill_id')->withoutGlobalScope('business');
    }

    public function row(): BelongsTo
    {
        return $this->belongsTo(PressOutsideRow::class, 'row_id')->withoutGlobalScope('business');
    }
}
