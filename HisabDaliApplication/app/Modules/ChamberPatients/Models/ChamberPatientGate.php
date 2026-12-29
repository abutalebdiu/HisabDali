<?php

namespace App\Modules\ChamberPatients\Models;

use App\Models\User;
use App\Modules\ChamberPatients\Support\PatientHouses;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M76.01 The opinion of a lawyer that lets chambers, or diagnostic centres (house, batch 45), keep names of patients, for the whole platform. Support\PatientGates is the only writer. Added by hand (batch 44). */
class ChamberPatientGate extends Model
{
    use HasUuids;

    protected $table = 'chamber_patient_gates';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['opinion_on' => 'date:Y-m-d', 'keep_months' => 'integer', 'shut_at' => 'datetime'];
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function shutter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shut_by');
    }

    /** @param Builder<ChamberPatientGate> $query */
    public function scopeNotShut(Builder $query): void
    {
        $query->whereNull('shut_at');
    }

    public function auditLabel(): string
    {
        return PatientHouses::gate((string) $this->house, 'title', [], 'bn');
    }
}
