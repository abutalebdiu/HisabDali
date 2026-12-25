<?php

namespace App\Modules\MessMeals\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Mess\Models\MessMember;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M54.03 Whose turn the bazar is, from and until which day. Written by MessMeals\Support\Turns only. Added by hand (batch 33). */
class MessTurn extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'mess_turns';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'until_on' => 'date:Y-m-d', 'done_at' => 'datetime', 'told_at' => 'datetime'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(MessMember::class)->withoutGlobalScope('business');
    }

    /** Is he in the mess on the whole of his turn? */
    public function memberHere(): bool
    {
        return $this->member !== null && $this->member->isHere($this->from_on->toDateString()) && $this->member->isHere($this->until_on->toDateString());
    }
}
