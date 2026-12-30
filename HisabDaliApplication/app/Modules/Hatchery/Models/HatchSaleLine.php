<?php

namespace App\Modules\Hatchery\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M85.05 One row of a sale: so much of a lot, as it was said and in grams or pieces, with the extra ones that were given free. Added by hand (batch 47). */
class HatchSaleLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Units a price may be for, with how many grams or pieces they hold. */
    public const UNITS = [HatchLot::SPAWN => ['gram' => 1, 'kg' => 1000], HatchLot::FRY => ['piece' => 1, 'hundred' => 100, 'thousand' => 1000]];

    protected $table = 'hatch_sale_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['qty' => 'integer', 'free_qty' => 'integer', 'rate_paisa' => 'integer', 'amount_paisa' => 'integer'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(HatchSale::class, 'hatch_sale_id')->withoutGlobalScope('business');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(HatchLot::class, 'hatch_lot_id')->withoutGlobalScope('business');
    }
}
