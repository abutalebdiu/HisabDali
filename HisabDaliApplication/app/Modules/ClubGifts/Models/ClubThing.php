<?php

namespace App\Modules\ClubGifts\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\CommunityWorks\Models\CommunityWork;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M51.02 A gift to a club that is not money: rice, blankets, books. No
 * voucher and no sum; what it is worth is words. party_id null = without a
 * name. Written by Support\Things only. Added by hand (batch 31).
 */
class ClubThing extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'club_things';

    protected $fillable = [];

    protected $attributes = ['hide_name' => false];

    protected function casts(): array
    {
        return ['number' => 'integer', 'hide_name' => 'boolean', 'got_on' => 'date:Y-m-d', 'approval_on' => 'date:Y-m-d', 'cancelled_at' => 'datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function work(): BelongsTo
    {
        return $this->belongsTo(CommunityWork::class, 'operation_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "JD-12": the number on its paper. */
    public function label(): string
    {
        return 'JD-'.$this->number;
    }
}
