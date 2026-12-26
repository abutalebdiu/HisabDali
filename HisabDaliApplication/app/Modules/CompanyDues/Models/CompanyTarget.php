<?php

namespace App\Modules\CompanyDues\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M60.03 What a company wants a shop to buy in some days, and what it says it gives for that. Written only by Targets. Added by hand (batch 36). */
class CompanyTarget extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const MEASURES = ['money', 'kg', 'bags'];

    protected $table = 'company_targets';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'date', 'to_on' => 'date', 'target_amount' => 'integer', 'reward_percent' => 'decimal:2', 'reward_rate_paisa' => 'integer'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'company_target';
    }

    public function auditLabel(): string
    {
        return (string) $this->party?->name;
    }
}
