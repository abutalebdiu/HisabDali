<?php

namespace App\Modules\ColdRents\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\ColdOuts\Models\ColdOut;
use App\Modules\ColdRooms\Models\ColdSeason;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M61.03 A bill of rent: what the sale behind it (voucher_id) does not know. undone_at follows the voucher (RentKeeper). Written only by Rents. Added by hand (batch 37). */
class ColdBill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'cold_bills';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'sacks' => 'integer', 'undone_at' => 'datetime'];
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(ColdSeason::class, 'season_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id')->withoutGlobalScope('business');
    }

    public function out(): BelongsTo
    {
        return $this->belongsTo(ColdOut::class, 'out_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id')->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ColdRentLine::class, 'bill_id')->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function stands(): bool
    {
        return $this->undone_at === null;
    }

    /** The number people see: the sale's. */
    public function number(): string
    {
        return (string) $this->voucher?->number;
    }

    public function auditType(): string
    {
        return 'cold_bill';
    }

    public function auditLabel(): string
    {
        return $this->number();
    }
}
