<?php

namespace App\Modules\BusinessTypes\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Added by hand: one change of a business type, with who, when, why and the
 * values before and after (FR-M31.02-07; stand-in until the audit log takes
 * these). Written once, never edited.
 */
class BusinessTypeChange extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function businessType(): BelongsTo
    {
        return $this->belongsTo(BusinessType::class);
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /** Names of the fields that changed. @return list<string> */
    public function changedFields(): array
    {
        $before = (array) $this->before;
        $after = (array) $this->after;

        return array_values(array_filter(array_keys($after), fn ($k) => ($before[$k] ?? null) !== $after[$k]));
    }
}
