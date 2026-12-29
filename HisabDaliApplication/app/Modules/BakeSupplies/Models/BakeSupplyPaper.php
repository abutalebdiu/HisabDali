<?php

namespace App\Modules\BakeSupplies\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Stock\Models\StockEntry;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M67.04 A paper of one stop: the sale, a return, goods out or home, waste. Added by hand (batch 40). */
class BakeSupplyPaper extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const SALE = 'sale';

    public const RETURN = 'return';

    /** To an own outlet, and home from there. */
    public const OUT = 'out';

    public const HOME = 'home';

    public const WASTE = 'waste';

    public $timestamps = false;

    protected $table = 'bake_supply_papers';

    protected $guarded = ['*'];

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class, 'stock_entry_id')->withoutGlobalScope('business');
    }

    public function stands(): bool
    {
        return $this->voucher_id !== null ? $this->voucher?->status === Voucher::POSTED : $this->entry !== null && ! $this->entry->isReversed();
    }

    public function number(): string
    {
        return (string) ($this->voucher?->number ?? $this->entry?->number);
    }
}
