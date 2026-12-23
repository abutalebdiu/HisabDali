<?php

namespace App\Modules\AirTickets\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Modules\TravelPackages\Models\TravelGroup;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M44.04 Air tickets sold in one go: one customer, one supplier, one way, one voucher, one ticket or more. Written only by Support\Tickets. Added by hand (batch 27). */
class AirTicketSale extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['one_way', 'return', 'multi'];

    protected $table = 'air_ticket_sales';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['issued_on' => 'date:Y-m-d'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'supplier_id')->withoutGlobalScope('business');
    }

    public function airline(): BelongsTo
    {
        return $this->belongsTo(Airline::class)->withoutGlobalScope('business');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(TravelGroup::class, 'group_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(AirTicket::class, 'sale_id')->withoutGlobalScope('business')->orderBy('no');
    }

    /** "ঢাকা → জেদ্দা", "ঢাকা → জেদ্দা → ঢাকা", "ঢাকা → দুবাই, লন্ডন → ঢাকা". */
    public function way(): string
    {
        return match ($this->kind) {
            'return' => $this->from_place.' → '.$this->to_place.' → '.$this->from_place,
            'multi' => $this->from_place.' → '.(filled($this->via) ? $this->via.' → ' : '').$this->to_place,
            default => $this->from_place.' → '.$this->to_place,
        };
    }

    public function auditType(): string
    {
        return 'air_ticket_sale';
    }

    public function auditLabel(): string
    {
        return $this->way();
    }
}
