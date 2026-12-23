<?php

namespace App\Modules\LaundryOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\LaundryPrices\Models\LaundryGarment;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M43.01 One piece of clothes with its tag ("123-4"). Made by App\Modules\LaundryOrders\Support\Orders; state and step after that by App\Modules\LaundryWork\Support\Work. Added by hand (batch 27). */
class LaundryPiece extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const IN = 'in';

    public const WORKING = 'working';

    public const DONE = 'done';

    public const GIVEN = 'given';

    public const MISSING = 'missing';

    public const DAMAGED = 'damaged';

    public const STATES = [self::IN, self::WORKING, self::DONE, self::GIVEN, self::MISSING, self::DAMAGED];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'given_at' => 'immutable_datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LaundryOrder::class, 'order_id')->withoutGlobalScope('business');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(LaundryLine::class, 'line_id')->withoutGlobalScope('business');
    }

    public function garment(): BelongsTo
    {
        return $this->belongsTo(LaundryGarment::class, 'garment_id')->withoutGlobalScope('business');
    }

    /** "১২৩-৪" */
    public function tagText(): string
    {
        return Display::digits((string) $this->tag);
    }
}
