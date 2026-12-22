<?php

namespace App\Modules\Agents\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M19.07 One job of a settlement: the buyer's money, the fee, or both. Added by hand (batch 17). */
class AgentSettlementLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'agent_settlement_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['cash_paisa' => 'integer', 'fee_paisa' => 'integer'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(AgentJob::class, 'agent_job_id')->withoutGlobalScope('business');
    }
}
