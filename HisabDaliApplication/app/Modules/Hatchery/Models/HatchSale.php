<?php

namespace App\Modules\Hatchery\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M85.05 Spawn and fry sold to one buyer on one paper: one voucher livestock_sale with a line for each round. Written only by Support\HatchSales. Added by hand (batch 47). */
class HatchSale extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'hatch_sales';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'total_paisa' => 'integer', 'carriage_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(HatchSaleLine::class)->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('undone_at'));
    }

    public function auditType(): string
    {
        return 'hatch_sale';
    }

    public function auditLabel(): string
    {
        return (string) $this->voucher?->number;
    }
}
