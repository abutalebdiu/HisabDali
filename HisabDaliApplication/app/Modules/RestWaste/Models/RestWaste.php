<?php

namespace App\Modules\RestWaste\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\DishUses\Models\RestUse;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Models\StockEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** M82.04 One dish or raw material that was not sold. Written only by Support\Waste; whether it stands is read from its paper. Added by hand (batch 46). */
class RestWaste extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const COOKED = 'cooked';

    public const RAW = 'raw';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date', 'undone_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    /** The raw material it took out of the stock, of a dish with a recipe. */
    public function dishUse(): HasOne
    {
        return $this->hasOne(RestUse::class, 'form_key')->withoutGlobalScope('business')->where('kind', RestUse::WASTE);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class, 'stock_entry_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function stands(): bool
    {
        return $this->undone_at === null && $this->dishUse?->state !== 'undone' && ($this->stock_entry_id === null || ! $this->entry->isReversed());
    }

    /** Not taken back, here or on the page of its paper. */
    public function scopeStanding(Builder $q): Builder
    {
        return $q->whereNull('rest_wastes.undone_at')
            ->whereNotExists(fn ($u) => $u->selectRaw('1')->from('rest_uses as wu')->whereColumn('wu.business_id', 'rest_wastes.business_id')->whereColumn('wu.form_key', 'rest_wastes.id')->where('wu.state', 'undone'))
            ->where(fn ($w) => $w->whereNull('rest_wastes.stock_entry_id')->orWhereExists(fn ($e) => $e->selectRaw('1')->from('stock_entries as we')->whereColumn('we.id', 'rest_wastes.stock_entry_id')->where('we.status', StockEntry::POSTED)));
    }

    /** What it did cost in paisa, as SQL: raw material taken out for the dish, or the worth on the stock paper. */
    public static function costSql(): string
    {
        return "(coalesce((select sum(l.cost_paisa) from rest_uses u join rest_use_lines l on l.use_id = u.id and l.state = 'taken' where u.business_id = rest_wastes.business_id and u.form_key = rest_wastes.id), 0) + coalesce((select e.total_paisa from stock_entries e where e.id = rest_wastes.stock_entry_id), 0))";
    }
}
