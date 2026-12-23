<?php

namespace App\Modules\LaundryPrices\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M43.02 A kind of work (wash and iron, dry wash). For a bill take the item
 * from LaundryItems::of($work): it is there even when somebody archived it
 * on the page of products. Written by App\Modules\LaundryPrices\Support\Catalog.
 * Added by hand (batch 27).
 */
class LaundryWork extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PIECE = 'piece';

    public const KG = 'kg';

    public const UNITS = [self::PIECE, self::KG];

    protected $table = 'laundry_works';

    protected $guarded = ['*'];

    protected $attributes = ['unit' => self::PIECE, 'days' => 2, 'active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return ['days' => 'integer', 'active' => 'boolean', 'sort' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(LaundryPrice::class, 'work_id')->withoutGlobalScope('business');
    }

    public function byKilo(): bool
    {
        return $this->unit === self::KG;
    }

    /** Name in the page language (or the one given). */
    public function label(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'en' && filled($this->name_en) ? (string) $this->name_en : (string) $this->name_bn;
    }

    public function auditType(): string
    {
        return 'laundry_work';
    }

    public function auditLabel(): string
    {
        return (string) $this->name_bn;
    }
}
