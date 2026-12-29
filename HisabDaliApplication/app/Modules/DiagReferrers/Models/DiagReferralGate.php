<?php

namespace App\Modules\DiagReferrers\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M77.03 The opinion of a lawyer that lets diagnostic centres reckon money for referring doctors, for the whole platform. Support\ReferralGates is the only writer. Added by hand (batch 45). */
class DiagReferralGate extends Model
{
    use HasUuids;

    protected $table = 'diag_referral_gates';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['opinion_on' => 'date:Y-m-d', 'shut_at' => 'datetime'];
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function shutter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shut_by');
    }

    /** @param Builder<DiagReferralGate> $query */
    public function scopeNotShut(Builder $query): void
    {
        $query->whereNull('shut_at');
    }

    public function auditLabel(): string
    {
        return (string) __('diag_referral_gates.title', [], 'bn');
    }
}
