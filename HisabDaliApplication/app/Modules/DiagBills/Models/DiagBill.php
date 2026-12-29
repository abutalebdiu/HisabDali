<?php

namespace App\Modules\DiagBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\ChamberPatients\Models\ChamberPatient;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M77.02 A bill of a diagnostic centre: a number, a day, its tests and what
 * was paid. label() is all that may stand in a voucher, a notice, an SMS or
 * the change log: never a name and never a test. Written by Support\Bills
 * only. Added by hand (batch 45).
 */
class DiagBill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    public const CANCELLED = 'cancelled';

    /** Why less is taken: a fixed list, no words of anybody. */
    public const LESS_WHY = ['poor', 'known', 'doctor', 'staff', 'other'];

    /** Why a bill is taken back. */
    public const CANCEL_WHY = ['not_done', 'wrong_bill', 'twice', 'other'];

    protected $table = 'diag_bills';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::OPEN, 'less_paisa' => 0];

    protected function casts(): array
    {
        return ['number' => 'integer', 'day' => 'date:Y-m-d', 'gross_paisa' => 'integer', 'less_paisa' => 'integer', 'net_paisa' => 'integer', 'ready_by' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    /** All tests, also those left out. */
    public function lines(): HasMany
    {
        return $this->hasMany(DiagBillLine::class, 'bill_id')->withoutGlobalScope('business')->orderBy('sort')->orderBy('id');
    }

    /** The tests that stand. */
    public function live(): HasMany
    {
        return $this->lines()->where('state', DiagBillLine::ON);
    }

    public function money(): HasMany
    {
        return $this->hasMany(DiagBillMoney::class, 'bill_id')->withoutGlobalScope('business')->orderBy('number');
    }

    /** Only for a page behind patient.view while the gate is open. */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(ChamberPatient::class, 'patient_id')->withoutGlobalScope('business');
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('diag_bills.state', self::OPEN);
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    /** "বিল ১২৩": never a name, never a test. */
    public function label(?string $locale = null): string
    {
        return (string) __('diag_bills.number', ['n' => ChamberSettings::num($this->number, $locale)], $locale);
    }

    public function auditType(): string
    {
        return 'diag_bill';
    }

    public function auditLabel(): string
    {
        return $this->label('bn');
    }
}
