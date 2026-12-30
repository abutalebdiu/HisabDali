<?php

namespace App\Modules\GarageJobs\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M84.02 One step of a job card: from, to, who, when. Written by App\Modules\GarageJobs\Support\Steps. Added by hand (batch 47). */
class GarageJobMove extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['before' => 'array', 'made_at' => 'immutable_datetime', 'undone_at' => 'immutable_datetime'];
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by');
    }
}
