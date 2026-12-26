<?php

namespace App\Modules\ColdLots\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\ColdOuts\Models\ColdOutLine;
use App\Modules\ColdRooms\Models\ColdRoom;
use App\Modules\ColdRooms\Models\ColdSeason;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M61.02 Sacks one farmer brought in at once. "left" = sacks still there (ColdLots::rows loads it with the lot); where they lie: places. Written only by LotDesk. Added by hand (batch 37). */
class ColdLot extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'cold_lots';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['lot_no' => 'integer', 'slip_no' => 'integer', 'sacks' => 'integer', 'kilos' => 'decimal:3', 'in_on' => 'date:Y-m-d', 'rent_paisa' => 'integer', 'slip_copies' => 'integer', 'undone_at' => 'datetime'];
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(ColdSeason::class, 'season_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id')->withoutGlobalScope('business');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(ColdRoom::class, 'room_id')->withoutGlobalScope('business');
    }

    public function places(): HasMany
    {
        return $this->hasMany(ColdPlace::class, 'lot_id')->withoutGlobalScope('business')->orderByDesc('sacks');
    }

    public function moves(): HasMany
    {
        return $this->hasMany(ColdMove::class, 'lot_id')->withoutGlobalScope('business')->orderBy('created_at');
    }

    public function counts(): HasMany
    {
        return $this->hasMany(ColdCount::class, 'lot_id')->withoutGlobalScope('business')->orderBy('created_at');
    }

    public function outLines(): HasMany
    {
        return $this->hasMany(ColdOutLine::class, 'lot_id')->withoutGlobalScope('business')->orderBy('created_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function stands(): bool
    {
        return $this->undone_at === null;
    }

    /** "আলু · ডায়মন্ড" */
    public function goodsLabel(): string
    {
        return $this->goods.(filled($this->variety) ? ' · '.$this->variety : '');
    }

    public function auditType(): string
    {
        return 'cold_lot';
    }

    public function auditLabel(): string
    {
        return '#'.$this->slip_no;
    }
}
