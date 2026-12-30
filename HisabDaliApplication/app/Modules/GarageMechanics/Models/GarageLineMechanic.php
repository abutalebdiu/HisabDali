<?php

namespace App\Modules\GarageMechanics\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M84.04 Who did a line of labour of a job card, with his share. Written by App\Modules\GarageMechanics\Support\Hands only. Added by hand (batch 47). */
class GarageLineMechanic extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['share' => 'integer', 'line_no' => 'integer'];
    }

    public function mechanic(): BelongsTo
    {
        return $this->belongsTo(GarageMechanic::class, 'mechanic_id')->withoutGlobalScope('business');
    }
}
