<?php

namespace App\Modules\CropAlerts\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Membership;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M28.02 Somebody who gets the alerts by SMS: a member of the business or somebody of its own list of people. Written only by AlertPeople. Added by hand (batch 25). */
class CropAlertPerson extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'crop_alert_people';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['agreed_at' => 'datetime'];
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function name(): string
    {
        return (string) ($this->party?->name ?? $this->membership?->name);
    }

    /** Null when no SMS may go to this person: left the business, has no number, or asked for none. */
    public function mobile(): ?string
    {
        if ($this->party !== null) {
            return $this->party->canGetSms() ? (string) $this->party->mobile : null;
        }

        return $this->membership?->status === Membership::ACTIVE && filled($this->membership->mobile) ? (string) $this->membership->mobile : null;
    }
}
