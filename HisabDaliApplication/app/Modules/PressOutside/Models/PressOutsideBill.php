<?php

namespace App\Modules\PressOutside\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M46.05 A bill of a supplier for work done outside; its money is the voucher press_outside. Written only by Support\OutsideBills. Added by hand (batch 29). */
class PressOutsideBill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DONE = 'done';

    public const UNDONE = 'undone';

    protected $table = 'press_outside_bills';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'total_paisa' => 'integer', 'paid_paisa' => 'integer'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(PressOutsideBillRow::class, 'bill_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function isDone(): bool
    {
        return $this->state === self::DONE;
    }

    public function auditType(): string
    {
        return 'press_outside_bill';
    }

    public function auditLabel(): string
    {
        return (string) ($this->voucher?->number ?? $this->bill_no);
    }
}
