<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M31.03 One module of one business, switched on or off, with the owner's settings of it (ModuleRegistry\Support\ModuleSettings). */
class BusinessModule extends Model
{
    use HasUuids;

    protected $fillable = ['business_id', 'module', 'enabled'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'settings' => 'array', 'off_at' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
