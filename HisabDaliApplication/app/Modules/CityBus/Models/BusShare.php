<?php

namespace App\Modules\CityBus\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M40.03 A time whose income was shared among the owners of a bus, as it was worked out then. Written only by App\Modules\CityBus\Support\Sharing. Added by hand (batch 26). */
class BusShare extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const POSTED = 'posted';

    public const UNDONE = 'undone';

    protected $table = 'bus_shares';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'to_on' => 'date:Y-m-d', 'income_paisa' => 'integer', 'cost_paisa' => 'integer', 'late_paisa' => 'integer', 'carried_paisa' => 'integer', 'fee_paisa' => 'integer',
            'result_paisa' => 'integer', 'days_run' => 'integer', 'counted' => 'array', 'detail' => 'array', 'undone_at' => 'datetime'];
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->where('bus_shares.state', self::POSTED);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function terms(): BelongsTo
    {
        return $this->belongsTo(BusTerms::class, 'bus_terms_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(BusSharePart::class)->withoutGlobalScope('business')->orderByRaw('party_id IS NOT NULL')->orderByDesc('percent_bp')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function stands(): bool
    {
        return $this->state === self::POSTED;
    }

    public function auditType(): string
    {
        return 'bus_share';
    }

    public function auditLabel(): string
    {
        return ($this->asset === null ? '' : Vehicles::label($this->asset).' · ').Display::date($this->from_on).' - '.Display::date($this->to_on);
    }
}
