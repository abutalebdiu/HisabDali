<?php

namespace App\Modules\PaymentSecurity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M26.09 A point of the payment security test that a person has seen done and signed. Written only by PaymentSecurity. Added by hand (batch 16). */
class PaymentSecuritySign extends Model
{
    use HasUuids;

    protected $table = 'payment_security_signs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['done_on' => 'date:Y-m-d', 'withdrawn_at' => 'datetime'];
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function auditType(): string
    {
        return 'payment_security_sign';
    }

    public function auditLabel(): string
    {
        return $this->point.($this->gateway === null ? '' : ' '.$this->gateway);
    }
}
