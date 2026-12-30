<?php

namespace App\Modules\RestMenu\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M82.01 A dish in one size: an ordinary item of the counter and the stock. Written only by Support\MenuBook. Added by hand (batch 46). */
class RestDishSize extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const FULL = 'full';

    public const HALF = 'half';

    public const OTHER = 'other';

    protected $table = 'rest_dish_sizes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sort' => 'integer', 'in_use' => 'boolean'];
    }

    public function dish(): BelongsTo
    {
        return $this->belongsTo(RestDish::class, 'dish_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    /** ফুল, হাফ or the house's own word. */
    public function sizeWord(): string
    {
        return $this->size === self::OTHER ? (string) $this->word : (string) __('rest_menu.sizes.'.$this->size);
    }
}
