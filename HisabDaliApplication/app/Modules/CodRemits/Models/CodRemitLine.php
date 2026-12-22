<?php

namespace App\Modules\CodRemits\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\SellerOrders\Models\SellerOrder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M18.07 One order of a remit: what should have come and what did; written only by CodRemits. Added by hand (batch 16). */
class CodRemitLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const REASONS = ['short', 'not_given', 'disputed'];

    protected $table = 'cod_remit_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['expected_paisa' => 'integer', 'handed_paisa' => 'integer', 'charge_paisa' => 'integer'];
    }

    public function remit(): BelongsTo
    {
        return $this->belongsTo(CodRemit::class, 'cod_remit_id')->withoutGlobalScope('business');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function shortPaisa(): int
    {
        return max(0, $this->expected_paisa - $this->handed_paisa);
    }

    public function extraPaisa(): int
    {
        return max(0, $this->handed_paisa - $this->expected_paisa);
    }
}
