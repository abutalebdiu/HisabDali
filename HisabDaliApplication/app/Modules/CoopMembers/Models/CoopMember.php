<?php

namespace App\Modules\CoopMembers\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M49.01 What is written of a member of an association beside the party and
 * the row of community_people (number, since, until, note). Its fields are in
 * crud/coop_members.php. Added by hand (batch 30); written by Support\Members
 * only.
 */
class CoopMember extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'coop_members';

    protected $fillable = [];

    protected $attributes = ['sms_ok' => false];

    protected function casts(): array
    {
        return ['sms_ok' => 'boolean', 'sms_ok_on' => 'date:Y-m-d', 'passbook_printed_at' => 'datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function introducer(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'introducer_id')->withoutGlobalScope('business');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CoopGroup::class)->withoutGlobalScope('business');
    }

    /** Who wrote that SMS are welcome, or not any more. */
    public function smsWriter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sms_ok_by');
    }
}
