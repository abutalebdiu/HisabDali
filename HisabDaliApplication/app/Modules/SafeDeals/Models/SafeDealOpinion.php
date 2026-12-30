<?php

namespace App\Modules\SafeDeals\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M80.18 The opinion of a lawyer, with the written answer about who may keep the money, that opens safe deals for the platform. Support\SafeDealGates is the only writer. Added by hand (batch 48). */
class SafeDealOpinion extends Model
{
    use HasUuids;

    /** Who wrote that the company may keep money for private sellers: Bangladesh Bank, or the licensed company itself. */
    public const FROM = ['bank', 'company'];

    protected $table = 'safe_deal_gates';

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

    /** @param Builder<SafeDealOpinion> $query */
    public function scopeNotShut(Builder $query): void
    {
        $query->whereNull('shut_at');
    }

    public function auditLabel(): string
    {
        return (string) __('safe_deals_admin.gate.title', [], 'bn');
    }
}
