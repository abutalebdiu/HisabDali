<?php

namespace App\Modules\ColdRooms\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M61.03 Rent of a sack for the whole season, for goods in words; with party_id the price of one farmer. Added by hand (batch 37). */
class ColdRate extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'cold_rates';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sack_kilos' => 'integer', 'rent_paisa' => 'integer'];
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(ColdSeason::class, 'season_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id')->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'cold_rate';
    }

    public function auditLabel(): string
    {
        return (string) $this->goods;
    }
}
