<?php

namespace App\Modules\DriverLedger\Models;

use App\Models\Business;
use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M38.06 The business lets one driver see the own account. An open row alone
 * shows nothing: DriverViews says whether somebody may see it now. The
 * person's side has no business open, so everything is read there without the
 * business scope. Written only by DriverViews. Added by hand (batch 24).
 */
class DriverView extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'driver_views';

    protected $guarded = ['*'];

    protected $attributes = ['made_link' => false];

    protected function casts(): array
    {
        return ['made_link' => 'boolean', 'told_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(PartyLink::class, 'party_link_id')->withoutGlobalScope('business');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('driver_views.closed_at');
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    public function auditType(): string
    {
        return 'driver_view';
    }

    public function auditLabel(): string
    {
        return (string) $this->party?->name;
    }
}
