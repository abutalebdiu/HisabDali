<?php

namespace App\Modules\Parties\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M10.04 One role of a party (several per person). */
class PartyRole extends Model
{
    use HasUuids;

    protected $fillable = ['role_key'];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }
}
