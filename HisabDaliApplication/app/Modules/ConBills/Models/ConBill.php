<?php

namespace App\Modules\ConBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\ConProjects\Models\ConProject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M45.05 One running bill: draft, sent, certified (in the books) or cancelled. Written only by Support\Bills. Added by hand (batch 28). */
class ConBill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DRAFT = 'draft';

    public const SENT = 'sent';

    public const CERTIFIED = 'certified';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::DRAFT, self::SENT, self::CERTIFIED, self::CANCELLED];

    protected $attributes = ['state' => self::DRAFT, 'basis' => 'this', 'is_final' => false, 'retention_paisa' => 0, 'advance_paisa' => 0, 'other_paisa' => 0];

    protected $table = 'con_bills';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'no' => 'integer', 'is_final' => 'boolean', 'billed_on' => 'date:Y-m-d', 'from_day' => 'date:Y-m-d', 'to_day' => 'date:Y-m-d', 'sent_on' => 'date:Y-m-d', 'certified_on' => 'date:Y-m-d',
            'claim_paisa' => 'integer', 'certified_paisa' => 'integer', 'retention_paisa' => 'integer', 'advance_paisa' => 'integer', 'other_paisa' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ConProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ConBillLine::class, 'bill_id')->withoutGlobalScope('business')->orderBy('no');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ConBillPayment::class, 'bill_id')->withoutGlobalScope('business');
    }

    public function isDraft(): bool
    {
        return $this->state === self::DRAFT;
    }

    /** Passed by the client and in the books. */
    public function isCertified(): bool
    {
        return $this->state === self::CERTIFIED;
    }

    /** May it still be changed? */
    public function isEditable(): bool
    {
        return in_array($this->state, [self::DRAFT, self::SENT], true);
    }

    /** What the client is to pay of a certified bill: the rest is kept back or taken off. */
    public function payable(): int
    {
        return $this->isCertified() ? (int) $this->certified_paisa - $this->retention_paisa - $this->advance_paisa - $this->other_paisa : 0;
    }

    /** "চলতি বিল ৩", "শেষ বিল (৪)". */
    public function label(?string $locale = null): string
    {
        $no = ($locale ?? app()->getLocale()) === 'bn' ? strtr((string) $this->no, array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'])) : (string) $this->no;

        return (string) __('con_bills.bill_label.'.($this->is_final ? 'final' : 'running'), ['no' => $no], $locale);
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('con_bills.states.'.$this->state, [], $locale);
    }

    public function auditType(): string
    {
        return 'con_bill';
    }

    public function auditLabel(): string
    {
        return trim($this->project?->number().' '.$this->label('bn'));
    }
}
