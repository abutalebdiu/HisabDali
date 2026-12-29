<?php

namespace App\Modules\GearHires\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\EventGears\Support\GearSettings;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M68.05 Things lent for rent; its operation (GH-…) has the same key.
 *
 *     promised ─▶ out (given) ─▶ back (all settled, billed)
 *       └─▶ cancelled
 *
 * First made by hisab:crud gear_hires, then changed by hand (batch 41):
 * written only by App\Modules\GearHires\Support\Hires, its bill and its money
 * by App\Modules\GearHires\Support\HireMoney.
 */
class GearHire extends Model
{
    use BelongsToBusiness;

    public const PROMISED = 'promised';

    public const OUT = 'out';

    public const BACK = 'back';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::PROMISED, self::OUT, self::BACK, self::CANCELLED];

    /** The same as the status of the operation. */
    public const OPERATION = [self::PROMISED => 'planned', self::OUT => 'active', self::BACK => 'completed', self::CANCELLED => 'cancelled'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected $hidden = ['place'];

    protected function casts(): array
    {
        return [
            'place' => 'encrypted', 'out_on' => 'date:Y-m-d', 'back_on' => 'date:Y-m-d', 'gone_on' => 'date:Y-m-d', 'billed_on' => 'date:Y-m-d', 'cancelled_at' => 'immutable_datetime', 'days' => 'integer', 'carry_paisa' => 'integer', 'goods_paisa' => 'integer', 'discount_paisa' => 'integer',
            'late_paisa' => 'integer', 'damage_paisa' => 'integer', 'total_paisa' => 'integer', 'deposit_asked_paisa' => 'integer',
        ];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(GearHireLine::class, 'hire_id')->withoutGlobalScope('business')->orderBy('position');
    }

    /** Each time some of it came back; those that were taken back too. */
    public function backs(): HasMany
    {
        return $this->hasMany(GearHireBack::class, 'hire_id')->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Promised or out: still to be billed. */
    public function isOpen(): bool
    {
        return in_array($this->state, [self::PROMISED, self::OUT], true);
    }

    /** Days it is over its day; nothing once everything is written back. Needs the lines. */
    public function lateDays(): int
    {
        return $this->state === self::OUT && ! $this->isSettled() ? max(0, (int) $this->back_on->diffInDays(GearSettings::today(), false)) : 0;
    }

    /** Everything that went is written as whole, broken or missing. Needs the lines. */
    public function isSettled(): bool
    {
        return $this->lines->every(fn (GearHireLine $l) => $l->still() === 0);
    }

    /** "GH-26-…-0007" */
    public function code(): string
    {
        return (string) $this->operation?->code;
    }

    public function customer(): string
    {
        return (string) $this->party?->name;
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('gear_hires.states.'.$this->state, [], $locale);
    }

    /** "চেয়ার ২০০, টেবিল ২০" Needs the lines. */
    public function things(): string
    {
        return $this->lines->map(fn (GearHireLine $l) => $l->name.' '.Display::number($l->count()))->implode(', ');
    }

    /** Audit log subject type; the same as the operation of the hire. */
    public function auditType(): string
    {
        return 'operation';
    }

    public function auditLabel(): string
    {
        return $this->code();
    }
}
