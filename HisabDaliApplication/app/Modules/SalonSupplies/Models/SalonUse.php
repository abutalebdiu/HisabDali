<?php

namespace App\Modules\SalonSupplies\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\SalonBills\Models\SalonBill;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M42.05 Cosmetics used for one bill, or written by hand. Written only by Support\Usage. Added by hand (batch 26). */
class SalonUse extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'salon_uses';

    protected $guarded = ['*'];

    public const ASK = 'ask';

    public const DONE = 'done';

    public const SHORT = 'short';

    public const SKIPPED = 'skipped';

    public const UNDONE = 'undone';

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalonUseLine::class, 'use_id')->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(SalonBill::class, 'salon_bill_id')->withoutGlobalScope('business');
    }

    /** Things of it still have to be taken out of the stock. */
    public function isOpen(): bool
    {
        return in_array($this->state, [self::ASK, self::SHORT], true);
    }

    public function auditType(): string
    {
        return 'salon_use';
    }

    public function auditLabel(): string
    {
        return $this->day->toDateString();
    }
}
