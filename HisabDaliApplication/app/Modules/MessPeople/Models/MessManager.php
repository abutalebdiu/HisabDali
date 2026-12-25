<?php

namespace App\Modules\MessPeople\Models;

use App\Models\Business;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Mess\Models\MessMember;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M54.06 One time somebody runs the mess: a member, or the owner when
 * member_id is empty. "data" (encrypted) is the paper of the handover with
 * which it began, see Support\Handover. Written by Support\Managers only.
 * Added by hand (batch 33).
 */
class MessManager extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    protected $table = 'mess_managers';

    protected $guarded = ['*'];

    protected $hidden = ['data_enc'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'until_on' => 'date:Y-m-d', 'accepted_at' => 'datetime'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(MessMember::class)->withoutGlobalScope('business');
    }

    public function fromMember(): BelongsTo
    {
        return $this->belongsTo(MessMember::class, 'from_member_id')->withoutGlobalScope('business');
    }

    public function handedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_by');
    }

    /** @return array<string, mixed> the paper of the handover; [] when it began without one */
    public function sheet(): array
    {
        return (array) json_decode((string) $this->data, true);
    }

    /** Who runs the mess in this row, by name. */
    public function name(): string
    {
        return $this->member_id === null ? self::ownerName((string) $this->business_id) : (string) $this->member?->name();
    }

    /** The log names nobody of a mess. */
    public function auditLabel(): ?string
    {
        return null;
    }

    /** Who handed over, by name. */
    public function fromName(): string
    {
        return $this->from_member_id === null ? self::ownerName((string) $this->business_id) : (string) $this->fromMember?->name();
    }

    public static function ownerName(string $businessId): string
    {
        return (string) (Business::query()->with('owner')->find($businessId)?->owner?->name ?? __('mess_people.owner'));
    }
}
