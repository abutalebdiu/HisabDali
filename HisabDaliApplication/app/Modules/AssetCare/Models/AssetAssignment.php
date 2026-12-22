<?php

namespace App\Modules\AssetCare\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M33.04 One time somebody had an asset; to_at is empty while they have it. Written only by Holders. Added by hand (batch 21). */
class AssetAssignment extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const STATES = ['good', 'worn', 'damaged'];

    protected $table = 'asset_assignments';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_at' => 'datetime', 'to_at' => 'datetime', 'value_given' => 'float', 'value_back' => 'float'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class)->withoutGlobalScope('business');
    }

    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'given_by');
    }

    public function taker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('asset_assignments.to_at');
    }

    public function isOpen(): bool
    {
        return $this->to_at === null;
    }

    public function personName(): string
    {
        return (string) ($this->party_id !== null ? $this->party?->name : $this->membership?->name);
    }

    /** "party" or "member", and the id: the address of the person's page. @return array{0: string, 1: string} */
    public function personKey(): array
    {
        return $this->party_id !== null ? ['party', (string) $this->party_id] : ['member', (string) $this->membership_id];
    }

    public function auditType(): string
    {
        return 'asset_assignment';
    }

    public function auditLabel(): string
    {
        return ($this->asset?->label() ?? '').' · '.$this->personName();
    }
}
