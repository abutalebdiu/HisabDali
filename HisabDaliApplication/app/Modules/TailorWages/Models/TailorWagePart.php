<?php

namespace App\Modules\TailorWages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M62.04 Who did a part (cutting, sewing, finishing) of a piece that more than one worked on. Written by App\Modules\TailorWages\Support\Pieces. Added by hand (batch 38). */
class TailorWagePart extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }
}
