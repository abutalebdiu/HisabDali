<?php

namespace App\Modules\ColdOuts\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\ColdRents\Models\ColdBill;
use App\Modules\ColdRooms\Models\ColdSeason;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M61.03 Sacks of one farmer that went out together. Written only by OutDesk. Added by hand (batch 37). */
class ColdOut extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'cold_outs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['out_no' => 'integer', 'out_on' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(ColdSeason::class, 'season_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id')->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ColdOutLine::class, 'out_id')->withoutGlobalScope('business')->orderBy('created_at');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(ColdBill::class, 'out_id')->withoutGlobalScope('business')->orderBy('created_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function stands(): bool
    {
        return $this->undone_at === null;
    }

    public function sacks(): int
    {
        return (int) $this->lines->sum('sacks');
    }

    public function auditType(): string
    {
        return 'cold_out';
    }

    public function auditLabel(): string
    {
        return '#'.$this->out_no;
    }
}
