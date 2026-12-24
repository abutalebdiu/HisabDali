<?php

namespace App\Modules\MosqueDonations\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M48.02 A gift that is not money: rice, a carpet, cement. No voucher and no
 * sum; what it is worth is words. party_id null = without a name. Written by
 * Support\Things only. Added by hand (batch 30).
 */
class MosqueThing extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'mosque_things';

    protected $fillable = [];

    protected $attributes = ['hide_name' => false];

    protected function casts(): array
    {
        return ['number' => 'integer', 'hide_name' => 'boolean', 'got_on' => 'date:Y-m-d', 'cancelled_at' => 'datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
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
