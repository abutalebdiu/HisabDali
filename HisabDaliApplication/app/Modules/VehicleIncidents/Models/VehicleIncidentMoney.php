<?php

namespace App\Modules\VehicleIncidents\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M37.06 One sum of an incident: a cost, the driver's part, or money that came back; the voucher is the truth. Written only by Support\IncidentMoney. Added by hand (batch 24). */
class VehicleIncidentMoney extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const COST = 'cost';

    public const SHARE = 'share';

    public const RECOVERY = 'recovery';

    public const KINDS = [self::COST, self::SHARE, self::RECOVERY];

    /** What a cost is for. */
    public const COSTS = ['repair', 'treatment', 'compensation', 'fine', 'towing', 'papers', 'other'];

    /** Who gave money back. */
    public const SOURCES = ['insurer', 'other_side', 'other'];

    protected $table = 'vehicle_incident_money';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'amount_paisa' => 'integer'];
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(VehicleIncident::class, 'vehicle_incident_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Not taken back. */
    public function counts(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->whereExists(fn ($v) => $v->selectRaw('1')->from('vouchers')->whereColumn('vouchers.id', 'vehicle_incident_money.voucher_id')->where('vouchers.status', Voucher::POSTED));
    }
}
