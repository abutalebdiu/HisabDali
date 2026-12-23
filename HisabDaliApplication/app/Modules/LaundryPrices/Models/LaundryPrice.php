<?php

namespace App\Modules\LaundryPrices\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M43.02 What one garment costs with one kind of work; without a garment: a kilo. Written by App\Modules\LaundryPrices\Support\Prices. Added by hand (batch 27). */
class LaundryPrice extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'active' => 'boolean'];
    }

    public function garment(): BelongsTo
    {
        return $this->belongsTo(LaundryGarment::class, 'garment_id')->withoutGlobalScope('business');
    }

    public function work(): BelongsTo
    {
        return $this->belongsTo(LaundryWork::class, 'work_id')->withoutGlobalScope('business');
    }
}
