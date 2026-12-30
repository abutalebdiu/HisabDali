<?php

namespace App\Modules\FishSales\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M85.04 The slip of an arotdar, or the price of a direct sale. Written only by Support\Slips. Added by hand (batch 47). */
class FishSaleSlip extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fish_sale_slips';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['sold_on' => 'date:Y-m-d', 'undone_at' => 'datetime', 'total_paisa' => 'integer', 'commission_pct' => 'float', 'commission_paisa' => 'integer', 'kept' => 'array', 'kept_paisa' => 'integer', 'paid_paisa' => 'integer', 'last' => 'boolean'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(FishSale::class, 'fish_sale_id')->withoutGlobalScope('business');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(FishSaleSlipRow::class)->withoutGlobalScope('business');
    }

    public function trades(): HasMany
    {
        return $this->hasMany(FishSaleTrade::class)->withoutGlobalScope('business');
    }

    public function undoer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('fish_sale_slips.undone_at');
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    /** What was still owed when it was written. */
    public function duePaisa(): int
    {
        return $this->total_paisa - $this->commission_paisa - $this->kept_paisa - $this->paid_paisa;
    }

    public function auditType(): string
    {
        return 'fish_sale_slip';
    }

    public function auditLabel(): string
    {
        return (string) $this->sale?->auditLabel();
    }
}
