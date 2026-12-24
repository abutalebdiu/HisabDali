<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Models\StockLocation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M13.12 One line of a voucher (SRS R1 Part 1 "voucher_lines"). Kinds:
 * item (goods, moves stock), account (a heading or account), payment
 * (money paid or received, or a set-off) and charge (a cost on top,
 * Dr account_id / Cr paid_from_account_id, outside the totals).
 * Written only with its voucher by App\Modules\Vouchers\Support\Vouchers.
 */
class VoucherLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;
    use \App\Modules\Home\Support\KeepsHomeWords; // batch 32: the words of a home are encrypted

    public const ITEM = 'item';

    public const ACCOUNT = 'account';

    public const PAYMENT = 'payment';

    public const CHARGE = 'charge';

    public const KINDS = [self::ITEM, self::ACCOUNT, self::PAYMENT, self::CHARGE];

    /** Columns a caller may give on a line (Vouchers::create); everything else is the service's. */
    public const INPUT = [
        'line_kind', 'item_id', 'stock_location_id', 'account_id', 'party_id', 'description', 'qty', 'unit_id', 'factor',
        'qty_base', 'rate_paisa', 'amount_paisa', 'discount_paisa', 'operation_id', 'asset_id', 'ref_line_id',
        'paid_from_account_id', 'side', 'add_to_cost', 'meta',
    ];

    protected $table = 'voucher_lines';

    protected $guarded = ['id'];

    protected $attributes = [
        'discount_paisa' => 0,
        'add_to_cost' => false,
        'meta' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'qty' => 'decimal:3',
            'factor' => 'decimal:6',
            'qty_base' => 'decimal:3',
            'rate_paisa' => 'integer',
            'amount_paisa' => 'integer',
            'discount_paisa' => 'integer',
            'add_to_cost' => 'boolean',
            'meta' => 'array',
        ];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id')->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function paidFrom(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'paid_from_account_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function refLine(): BelongsTo
    {
        return $this->belongsTo(self::class, 'ref_line_id')->withoutGlobalScope('business');
    }

    /** Amount after the line's share of the header discount (what income, expense and stock post). */
    public function netPaisa(): int
    {
        return (int) $this->amount_paisa - (int) $this->discount_paisa;
    }
}
