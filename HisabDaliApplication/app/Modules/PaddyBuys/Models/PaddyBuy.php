<?php

namespace App\Modules\PaddyBuys\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\Num;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M61.01 The weighing behind a purchase of paddy. Whether it stands, its money and its dues are read from the voucher. Written only by Support\PaddyBuys. Added by hand (batch 37). */
class PaddyBuy extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'paddy_buys';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['sacks' => 'integer', 'maund_price_paisa' => 'integer'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    /** Thousandths of a kilo. */
    public function gross(): int
    {
        return Num::parse((string) $this->gross_kg, Num::QTY);
    }

    public function off(): int
    {
        return Num::parse((string) $this->off_kg, Num::QTY);
    }

    public function net(): int
    {
        return $this->gross() - $this->off();
    }

    public function maund(): int
    {
        return Num::parse((string) $this->maund_kg, Num::QTY);
    }

    public function auditType(): string
    {
        return 'paddy_buy';
    }

    public function auditLabel(): string
    {
        return (string) $this->voucher?->number;
    }
}
