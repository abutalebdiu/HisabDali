<?php

namespace App\Modules\ColdRents\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\ColdLots\Models\ColdLot;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M61.03 Sacks of a lot whose rent is in a bill. Added by hand (batch 37). */
class ColdRentLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'cold_rent_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['part' => 'integer', 'sacks' => 'integer', 'rent_paisa' => 'integer', 'stands' => 'boolean'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(ColdBill::class, 'bill_id')->withoutGlobalScope('business');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(ColdLot::class, 'lot_id')->withoutGlobalScope('business');
    }
}
