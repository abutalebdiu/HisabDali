<?php

namespace App\Modules\FatSales\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M59.04 Where one animal was sold, and till when it stays. Written only by Support\FatSales. Added by hand (batch 36). */
class FatSale extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fat_sales';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['keep_until' => 'date:Y-m-d', 'handed_on' => 'date:Y-m-d', 'line_no' => 'integer'];
    }

    public function trade(): BelongsTo
    {
        return $this->belongsTo(LivestockTrade::class, 'livestock_trade_id')->withoutGlobalScope('business');
    }

    /** Sold and still on the farm. */
    public function stays(): bool
    {
        return $this->handed_on === null && ! $this->trade->isUndone();
    }

    public function auditType(): string
    {
        return 'fat_sale';
    }

    public function auditLabel(): string
    {
        return (string) $this->trade?->unitRow?->asset?->name;
    }
}
