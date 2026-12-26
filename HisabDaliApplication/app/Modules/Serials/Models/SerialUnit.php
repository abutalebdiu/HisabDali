<?php

namespace App\Modules\Serials\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\PhoneGoods\Models\PhoneGood;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M63.01 One piece of a good with its IMEI or serial. Written only by
 * Serials\Support\Serials and SerialBook. state: in_stock, sold,
 * with_supplier (sent back), gone (not there any more, with a word),
 * dropped (written down by mistake, or its purchase was taken back). Added
 * by hand (batch 38).
 */
class SerialUnit extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const IN_STOCK = 'in_stock';

    public const SOLD = 'sold';

    public const WITH_SUPPLIER = 'with_supplier';

    public const GONE = 'gone';

    public const DROPPED = 'dropped';

    public const STATES = [self::IN_STOCK, self::SOLD, self::WITH_SUPPLIER, self::GONE, self::DROPPED];

    protected $table = 'serial_units';

    protected $guarded = ['*'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function good(): BelongsTo
    {
        return $this->belongsTo(PhoneGood::class, 'item_id', 'item_id')->withoutGlobalScope('business');
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'purchase_voucher_id')->withoutGlobalScope('business');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'sale_voucher_id')->withoutGlobalScope('business');
    }

    public function moves(): HasMany
    {
        return $this->hasMany(SerialMove::class)->withoutGlobalScope('business')->orderBy('id');
    }

    /** "IMEI 001… / 001…". */
    public function label(): string
    {
        return $this->number.($this->number2 ? ' / '.$this->number2 : '');
    }

    public function auditType(): string
    {
        return 'serial_unit';
    }

    public function auditLabel(): string
    {
        return $this->label();
    }
}
