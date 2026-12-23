<?php

namespace App\Modules\ConBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\ConProjects\Models\ConProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M45.05 VAT or income tax a client took off a payment, with the number of the client's paper and whether it is in hand. Added by hand (batch 28). */
class ConDeduction extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['vat', 'tax'];

    protected $table = 'con_deductions';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'paper_on' => 'date:Y-m-d', 'paper_got_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ConProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(ConMoneyEntry::class, 'entry_id')->withoutGlobalScope('business');
    }

    public function settled(): BelongsTo
    {
        return $this->belongsTo(ConMoneyEntry::class, 'settled_entry_id')->withoutGlobalScope('business');
    }

    /** Of payments that stand. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereHas('entry', fn ($q) => $q->standing());
    }

    public function hasPaper(): bool
    {
        return $this->paper_got_at !== null;
    }

    public function auditType(): string
    {
        return 'con_deduction';
    }

    public function auditLabel(): string
    {
        return (string) __('con_bills.deduction.'.$this->kind, [], 'bn');
    }
}
