<?php

namespace App\Modules\TailorOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use App\Modules\TailorMeasures\Models\TailorGarment;
use App\Modules\TailorMeasures\Models\TailorMeasure;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M62.02 One kind of clothes of an order, for one person. figures is an encrypted copy of the measurements of that day: hidden, only shown behind measure.view. Written by App\Modules\TailorOrders\Support\Orders. Added by hand (batch 37). */
class TailorLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'tailor_order_lines';

    protected $guarded = ['*'];

    protected $hidden = ['figures'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'pieces' => 'integer', 'list_paisa' => 'integer', 'price_paisa' => 'integer', 'swatch' => 'boolean', 'figures' => 'encrypted:array', 'measured_on' => 'date:Y-m-d'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TailorOrder::class, 'order_id')->withoutGlobalScope('business');
    }

    public function garment(): BelongsTo
    {
        return $this->belongsTo(TailorGarment::class, 'garment_id')->withoutGlobalScope('business');
    }

    public function clothItem(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'cloth_item_id')->withoutGlobalScope('business');
    }

    public function tags(): HasMany
    {
        return $this->hasMany(TailorPiece::class, 'line_id')->withoutGlobalScope('business')->orderBy('no');
    }

    /** "পাঞ্জাবি" or "পাঞ্জাবি (ছেলে)" */
    public function label(?string $locale = null): string
    {
        $name = ($locale ?? app()->getLocale()) === 'en' ? ($this->garment?->label('en') ?? $this->name) : $this->name;

        return $name.(filled($this->for_whom) ? ' ('.$this->for_whom.')' : '');
    }

    public function who(): string
    {
        return TailorMeasure::whoText($this->for_whom);
    }

    public function amountPaisa(): int
    {
        return $this->pieces * $this->price_paisa;
    }
}
