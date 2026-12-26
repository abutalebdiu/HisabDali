<?php

namespace App\Modules\TailorWages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\TailorMeasures\Models\TailorGarment;
use App\Modules\TailorOrders\Models\TailorPiece;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M62.04 A piece (or a part of it) in a reckoning with the rate of that day, or more or less by hand with a word. Written by App\Modules\TailorWages\Support\Reckon. Added by hand (batch 38). */
class TailorWageLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PIECE = 'piece';

    public const HAND = 'hand';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['urgent' => 'boolean', 'done_on' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'stands' => 'boolean'];
    }

    public function garment(): BelongsTo
    {
        return $this->belongsTo(TailorGarment::class, 'garment_id')->withoutGlobalScope('business');
    }

    public function piece(): BelongsTo
    {
        return $this->belongsTo(TailorPiece::class, 'piece_id')->withoutGlobalScope('business');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(TailorWageRun::class, 'run_id')->withoutGlobalScope('business');
    }
}
