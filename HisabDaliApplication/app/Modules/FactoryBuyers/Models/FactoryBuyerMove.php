<?php

namespace App\Modules\FactoryBuyers\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M70.05 One press of "delivered", "money" or "called off" and the paper it made. Added by hand (batch 42). */
class FactoryBuyerMove extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const HAND = 'hand';

    public const MONEY = 'money';

    public const OFF = 'off';

    protected $table = 'factory_buyer_moves';

    protected $guarded = ['*'];

    protected $hidden = ['took_by', 'vehicle', 'form_key'];

    protected function casts(): array
    {
        return ['took_by' => 'encrypted', 'vehicle' => 'encrypted', 'more' => 'array'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }
}
