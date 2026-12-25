<?php

namespace App\Modules\RentTerms\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M55.02 The rent from a month on, confirmed by the landlord, or a rise left out this time (skipped). The rent is encrypted. Written by Support\Agreements only. Added by hand (batch 34). */
class RentAgreementRent extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    protected $table = 'rent_agreement_rents';

    protected $guarded = ['*'];

    protected $attributes = ['skipped' => false];

    protected function casts(): array
    {
        return ['from_month' => 'date:Y-m-d', 'was_due_on' => 'date:Y-m-d', 'skipped' => 'boolean'];
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(RentAgreement::class, 'agreement_id')->withoutGlobalScope('business');
    }

    /** Paisa for a whole month; null when the rise was left out. */
    public function rent(): ?int
    {
        return $this->skipped ? null : (int) (((array) json_decode((string) $this->data, true))['rent'] ?? 0);
    }
}
