<?php

namespace App\Modules\ModuleRegistry\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Added by hand: one change of a module's rollout, with who, when and why
 * (FR-M31.02-07 style reason; stand-in until the audit log takes these).
 * Written once, never edited.
 */
class ModuleRolloutChange extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'module_rollout_changes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'districts' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(PlatformModule::class, 'module_id');
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
