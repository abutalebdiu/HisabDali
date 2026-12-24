<?php

namespace App\Modules\CoopProfit\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M49.05 The part of one member in the profit of a year. Written only by Support\ProfitShares. Added by hand (batch 31). */
class ProfitPart extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'coop_profit_parts';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['set_paisa' => 'integer', 'shares' => 'integer', 'share_months' => 'integer', 'saving_paisa' => 'integer', 'by_shares_paisa' => 'integer', 'by_savings_paisa' => 'integer', 'paisa' => 'integer'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function share(): BelongsTo
    {
        return $this->belongsTo(ProfitShare::class, 'share_id')->withoutGlobalScope('business');
    }
}
