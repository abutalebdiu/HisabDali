<?php

namespace App\Modules\Agents\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M19.05 What was asked and decided about an agent. Added by hand (batch 17). */
class AgentStep extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'agent_steps';

    protected $guarded = ['*'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
