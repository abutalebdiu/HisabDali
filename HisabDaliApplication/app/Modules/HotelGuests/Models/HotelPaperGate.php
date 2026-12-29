<?php

namespace App\Modules\HotelGuests\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M69.03 The opinion of a lawyer that opens the identity papers of hotel guests, for the whole platform. Support\PaperGates is the only writer. Added by hand (batch 41). */
class HotelPaperGate extends Model
{
    use HasUuids;

    protected $table = 'hotel_paper_gates';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['opinion_on' => 'date:Y-m-d', 'keep_days' => 'integer', 'pictures' => 'boolean', 'shut_at' => 'datetime'];
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function shutter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shut_by');
    }

    /** @param Builder<HotelPaperGate> $query */
    public function scopeNotShut(Builder $query): void
    {
        $query->whereNull('shut_at');
    }

    public function auditLabel(): string
    {
        return (string) __('hotel_papers.title', [], 'bn');
    }
}
