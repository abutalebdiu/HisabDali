<?php

namespace App\Modules\RestKitchen\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\RestOrders\Models\RestOrder;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M82.02 A slip for the kitchen. No price and no name of a guest stands on it. Written by App\Modules\RestKitchen\Support\Slips only. Added by hand (batch 46). */
class RestSlip extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** New food, another note, called off. */
    public const NEW = 'new';

    public const CHANGE = 'change';

    public const CANCEL = 'cancel';

    public const WAITING = 'waiting';

    public const COOKING = 'cooking';

    public const READY = 'ready';

    public const SERVED = 'served';

    public const STATES = [self::WAITING, self::COOKING, self::READY, self::SERVED];

    protected $table = 'rest_slips';

    protected $guarded = ['*'];

    protected $attributes = ['kind' => self::NEW, 'state' => self::WAITING];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'no' => 'integer', 'made_at' => 'immutable_datetime', 'cooking_at' => 'immutable_datetime', 'ready_at' => 'immutable_datetime', 'served_at' => 'immutable_datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(RestOrder::class, 'order_id')->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RestSlipLine::class, 'slip_id')->orderBy('position')->orderBy('id');
    }

    public function isFood(): bool
    {
        return $this->kind === self::NEW;
    }

    public function noText(): string
    {
        return Display::digits((string) $this->no);
    }
}
