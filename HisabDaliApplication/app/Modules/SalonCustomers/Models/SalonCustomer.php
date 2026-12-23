<?php

namespace App\Modules\SalonCustomers\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M42.06 What a salon keeps about one customer. "care" reads and writes as
 * plain text and is encrypted in the table. Written only by Customers.
 * Added by hand (batch 26).
 */
class SalonCustomer extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    /** How the customer said yes to SMS. */
    public const HOW = ['spoken', 'paper', 'phone'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['care_at' => 'datetime', 'sms_agreed_at' => 'datetime', 'sms_ended_at' => 'datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function usualStaff(): BelongsTo
    {
        return $this->belongsTo(SalonStaff::class, 'usual_staff_id')->withoutGlobalScope('business');
    }

    public function usualService(): BelongsTo
    {
        return $this->belongsTo(SalonService::class, 'usual_service_id')->withoutGlobalScope('business');
    }

    public function smsBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sms_by');
    }

    public function careBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'care_by');
    }

    public function agreesToSms(): bool
    {
        return $this->sms_agreed_at !== null;
    }
}
