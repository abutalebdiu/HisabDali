<?php

namespace App\Modules\Locations\Models;

use App\Models\User;
use App\Modules\Locations\Support\Import\PlaceImports;
use App\Modules\Locations\Support\Levels;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M03.05 One CSV file of places and its comparison (batch 50). Written only
 * by PlaceImports. Added by hand.
 */
class LocationImport extends Model
{
    use HasUuids;

    protected $table = 'location_imports';

    /** Written field by field in PlaceImports. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'counts' => 'array', 'samples' => 'array', 'rows_total' => 'integer', 'rows_done' => 'integer',
            'started_at' => 'datetime', 'validated_at' => 'datetime', 'applied_at' => 'datetime', 'cancelled_at' => 'datetime', 'files_deleted_at' => 'datetime',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function applier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }

    public function scopePlace(): ?Model
    {
        return $this->scope_level === null ? null : Levels::model($this->scope_level)::query()->find($this->scope_location_id);
    }

    public function counted(string $what): int
    {
        return (int) ($this->counts[$what] ?? 0);
    }

    /** The server is at work on it: the page looks again by itself. */
    public function working(): bool
    {
        return in_array($this->status, ['uploaded', 'validating', 'applying'], true);
    }

    public function canApply(): bool
    {
        return in_array($this->status, PlaceImports::CAN_APPLY, true) && $this->file_path !== null;
    }

    public function canCancel(): bool
    {
        return in_array($this->status, PlaceImports::CAN_CANCEL, true);
    }

    public function levelLabel(): string
    {
        return __('location_imports.levels.'.$this->level_type);
    }

    public function auditLabel(): string
    {
        return $this->file_name;
    }
}
