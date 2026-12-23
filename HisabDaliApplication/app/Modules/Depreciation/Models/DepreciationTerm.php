<?php

namespace App\Modules\Depreciation\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M33.05 The rule for one asset as somebody confirmed it. A change is a new row. Written only by Books. Added by hand (batch 25). */
class DepreciationTerm extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const STRAIGHT = 'straight';

    public const REDUCING = 'reducing';

    public const NONE = 'none';

    public const METHODS = [self::STRAIGHT, self::REDUCING, self::NONE];

    protected $table = 'asset_depreciation_terms';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'rate_bp' => 'integer', 'life_months' => 'integer', 'residual_paisa' => 'integer', 'cost_paisa' => 'integer', 'opening_paisa' => 'integer', 'used_from' => 'date:Y-m-d', 'effective_on' => 'date:Y-m-d',
            'confirmed_at' => 'datetime', 'dropped_at' => 'datetime'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function wears(): bool
    {
        return $this->method !== self::NONE;
    }
}
