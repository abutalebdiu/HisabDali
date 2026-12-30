<?php

namespace App\Modules\DishUses\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M82.03 The raw material of one sale, or of food thrown away. Written only by Support\Uses. Added by hand (batch 46). */
class RestUse extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const SALE = 'sale';

    public const WASTE = 'waste';

    protected $table = 'rest_uses';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RestUseLine::class, 'use_id')->withoutGlobalScope('business')->orderBy('item_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'sale_voucher_id')->withoutGlobalScope('business');
    }
}
