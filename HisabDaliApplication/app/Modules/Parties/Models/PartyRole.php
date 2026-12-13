<?php

namespace App\Modules\Parties\Models;

use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M10.04 One role of a party (several per person). archived_at NULL =
 * open; a time = closed (FR-M10.04-04).
 *
 * Adding a role the party already has is a no-op (SRS edge case
 * "Duplicates"); adding one that is closed opens it again with an audit
 * event (FR-M10.04-03, -05: a document whose party lacks the role adds
 * it, and a late document for a closed role reopens it). So every module
 * that does $party->roles()->create(['role_key' => ...]) gets this rule
 * without knowing about archived_at.
 */
class PartyRole extends Model
{
    use HasUuids;

    protected $fillable = ['role_key'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (PartyRole $role) {
            $existing = static::query()->where('party_id', $role->party_id)->where('role_key', $role->role_key)->first();

            if ($existing === null) {
                return null;
            }

            if ($existing->archived_at !== null) {
                $existing->forceFill(['archived_at' => null])->save();
                $party = Party::withoutGlobalScope('business')->find($existing->party_id);

                if ($party !== null) {
                    Audit::record('core.party.role.reopened', $party,
                        summary: __('parties.audit.role_reopened', ['name' => $party->name, 'role' => __('parties.roles.'.$role->role_key, [], 'bn')], 'bn'),
                        changes: ['role_key' => ['old' => null, 'new' => $role->role_key]],
                        business: (string) $party->business_id);
                }
            }

            // Nothing new to insert: the role row is there (open now).
            return false;
        });
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function isClosed(): bool
    {
        return $this->archived_at !== null;
    }
}
