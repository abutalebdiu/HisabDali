<?php

namespace App\Modules\SafeDeals\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M80.18 One step of a safe deal: who, what and when; never what somebody wrote. Added by hand (batch 48). */
class SafeDealStep extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'safe_deal_steps';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'paisa' => 'integer', 'created_at' => 'datetime'];
    }
}
