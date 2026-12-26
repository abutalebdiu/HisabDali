<?php

namespace App\Modules\ColdRooms\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M61.02 A season of the cold storage: from the first sacks to the last day to take them out. Added by hand (batch 37). */
class ColdSeason extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'cold_seasons';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'last_lot' => 'integer', 'last_out' => 'integer'];
    }

    public function rates(): HasMany
    {
        return $this->hasMany(ColdRate::class, 'season_id')->withoutGlobalScope('business')->orderBy('goods')->orderBy('sack_kilos');
    }

    public function auditType(): string
    {
        return 'cold_season';
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
