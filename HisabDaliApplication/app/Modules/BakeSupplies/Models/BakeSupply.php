<?php

namespace App\Modules\BakeSupplies\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M67.04 One stop of the round and the papers it made. Written only by Support\Supplies. Added by hand (batch 40). */
class BakeSupply extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'bake_supplies';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(BakeOutlet::class, 'bake_outlet_id')->withoutGlobalScope('business');
    }

    public function papers(): HasMany
    {
        return $this->hasMany(BakeSupplyPaper::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** As a whole; single papers may still have been taken back elsewhere. */
    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    public function auditType(): string
    {
        return 'bake_supply';
    }

    public function auditLabel(): string
    {
        return (string) $this->outlet?->label();
    }
}
