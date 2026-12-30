<?php

namespace App\Modules\FishSales\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M85.04 A harvest of one day and where the fish went. Written only by Support\FishSales. Added by hand (batch 47). */
class FishSale extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const AROT = 'arot';

    public const WHOLESALE = 'wholesale';

    public const RETAIL = 'retail';

    public const HOME = 'home';

    public const GIVEN = 'given';

    public const KINDS = [self::AROT, self::WHOLESALE, self::RETAIL, self::HOME, self::GIVEN];

    public const SENT = 'sent';

    public const SOLD = 'sold';

    protected $table = 'fish_sales';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['done_on' => 'date:Y-m-d', 'wait_until' => 'date:Y-m-d', 'undone_at' => 'datetime', 'serial' => 'integer', 'crates' => 'integer'];
    }

    public function rows(): HasMany
    {
        return $this->hasMany(FishSaleRow::class)->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function slips(): HasMany
    {
        return $this->hasMany(FishSaleSlip::class)->withoutGlobalScope('business')->orderBy('sold_on')->orderBy('created_at');
    }

    public function costs(): HasMany
    {
        return $this->hasMany(FishSaleCost::class)->withoutGlobalScope('business')->orderBy('created_at');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function undoer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('fish_sales.undone_at');
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    public function isArot(): bool
    {
        return $this->kind === self::AROT;
    }

    public function number(): string
    {
        return Display::digits((string) $this->serial);
    }

    public function auditType(): string
    {
        return 'fish_sale';
    }

    public function auditLabel(): string
    {
        return (string) __('fish_sales.label', ['n' => $this->serial], 'bn');
    }
}
