<?php

namespace App\Modules\PaymentSecurity\Models;

use App\Models\User;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M26.09 One run of the payment security test with all it found. Written only by PaymentSecurity. Added by hand (batch 16). */
class PaymentSecurityRun extends Model
{
    use HasUuids;

    protected $table = 'payment_security_runs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['passed' => 'boolean', 'musts' => 'integer', 'failed' => 'integer', 'findings' => 'array', 'gateways' => JsonObject::class, 'valid_until' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function runner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'run_by');
    }

    /** Still counts today. */
    public function isGood(): bool
    {
        return $this->ended_at === null && $this->valid_until !== null && $this->valid_until->isFuture();
    }

    /** Those that are not right first, the "must" ones before the rest. @return list<array<string, mixed>> */
    public function sorted(): array
    {
        $findings = array_values((array) $this->findings);
        usort($findings, fn (array $a, array $b) => [$a['ok'], ! $a['must']] <=> [$b['ok'], ! $b['must']]);

        return $findings;
    }

    public function auditType(): string
    {
        return 'payment_security_run';
    }

    public function auditLabel(): string
    {
        return $this->created_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i');
    }
}
