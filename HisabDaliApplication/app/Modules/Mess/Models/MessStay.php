<?php

namespace App\Modules\Mess\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M54.01 Who has a seat, from and until which day. Written by MessPeople\Support\Stays only. Added by hand (batch 33). */
class MessStay extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'mess_stays';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'until_on' => 'date:Y-m-d'];
    }

    public function seat(): BelongsTo
    {
        return $this->belongsTo(MessSeat::class)->withoutGlobalScope('business');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(MessMember::class)->withoutGlobalScope('business');
    }
}
