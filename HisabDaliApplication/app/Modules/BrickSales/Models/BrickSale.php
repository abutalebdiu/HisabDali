<?php

namespace App\Modules\BrickSales\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M72.04 The truck, driver and place of one sale of bricks. Written only by Support\BrickSales; everything else is read from the voucher. Added by hand (batch 43). */
class BrickSale extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'brick_sales';

    protected $guarded = ['*'];

    protected $hidden = ['truck', 'driver', 'place', 'form_key'];

    protected function casts(): array
    {
        return ['truck' => 'encrypted', 'driver' => 'encrypted', 'place' => 'encrypted'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'brick_sale';
    }

    public function auditLabel(): string
    {
        return (string) $this->voucher?->number;
    }
}
