<?php

namespace App\Modules\Rentals\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M39.03 A line added to the rent of a rental, or taken off it (discount). Written only by App\Modules\Rentals\Support\Charges. Added by hand (batch 24). */
class RentalCharge extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['extra_hours', 'extra_km', 'fuel', 'damage', 'toll', 'driver', 'other', 'discount'];

    public const DISCOUNT = 'discount';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'rate_paisa' => 'integer', 'amount_paisa' => 'integer'];
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class, 'operation_id', 'operation_id')->withoutGlobalScope('business');
    }

    /** With its sign in the bill. */
    public function signed(): int
    {
        return $this->kind === self::DISCOUNT ? -$this->amount_paisa : $this->amount_paisa;
    }
}
