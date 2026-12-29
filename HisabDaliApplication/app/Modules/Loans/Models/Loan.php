<?php

namespace App\Modules\Loans\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\Schedule;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Loans\Support\LoanSettings;
use App\Modules\Parties\Models\Party;
use App\Support\Sync\HasClientId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M13.05 One loan or দাদন of a business (SRS R1 Part 4b M13.05). Generated
 * by "php artisan hisab:crud loans", then hand-edited.
 *
 * The loan is also an operation (operation_id): its vouchers and ledger
 * lines carry that id, and its balance is summed from them by
 * App\Modules\Loans\Support\Loans::balance() (FR-M13.05-05). Made, changed
 * and settled only through the Loans service; money only through vouchers.
 */
class Loan extends Model
{
    use BelongsToBusiness;
    use HasClientId;
    use HasUuids;
    use \App\Modules\Home\Support\KeepsHomeWords; // batch 32: name, terms and notes of a loan of a home are encrypted

    public const ACTIVE = 'active';

    public const SETTLED = 'settled';

    public const KINDS = ['borrowing', 'dadan_taken', 'lending', 'dadan_given'];

    protected $table = 'loans';

    /** Everything is set by the Loans service. */
    protected $guarded = ['id'];

    protected $attributes = [
        'status' => self::ACTIVE,
        'fee_paisa' => 0,
        'is_opening' => false,
        'version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'started_on' => 'date:Y-m-d',
            'due_on' => 'date:Y-m-d',
            'ended_on' => 'date:Y-m-d',
            'opening_date' => 'date:Y-m-d',
            'first_due_on' => 'date:Y-m-d',
            'principal_paisa' => 'integer',
            'fee_paisa' => 'integer',
            'charge_per_instalment_paisa' => 'integer',
            'instalment_paisa' => 'integer',
            'instalment_count' => 'integer',
            'remind_before_days' => 'integer',
            'is_opening' => 'boolean',
            'planned_qty' => 'decimal:3',
            'planned_qty_entered' => 'decimal:3',
            'agreed_rate' => 'decimal:4',
            'version' => 'integer',
        ];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business')->withTrashed();
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function plannedUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'planned_unit_id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class)->withoutGlobalScope('business');
    }

    public function firstVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'first_voucher_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isSettled(): bool
    {
        return $this->status === self::SETTLED;
    }

    /** Given by an association to a member after its own request and approval (M49.03, batch 30): charge_account says where its service charge goes, and everything about it is done on /panel/coop_loans. */
    public function isMemberLoan(): bool
    {
        return $this->charge_account !== null;
    }

    /** Given ahead to a sardar or worker of a brick kiln (M72.03, batch 42): no interest, and private as a wage is. */
    public function isDadon(): bool
    {
        return $this->kept_by === 'brick';
    }

    /** Who borrowed from an association is private: such loans only for who may see them (batch 30); money given ahead at a brick kiln the same (batch 42). */
    public function scopeShown(Builder $query): Builder
    {
        return $query->unless(\App\Support\Access\Access::allows('community.association.loan.view'), fn (Builder $q) => $q->whereNull($this->qualifyColumn('charge_account')))
            ->unless(\App\Support\Access\Access::allows('commerce.brick.dadon.view'), fn (Builder $q) => $q->whereNull($this->qualifyColumn('kept_by')));
    }

    /** Money lent or borrowed by a person or a family (M52.04, batch 32): neither who nor how much goes into the change log, a schedule or a notice. */
    public function isAtHome(): bool
    {
        return \App\Modules\Home\Support\Home::isPrivate((string) $this->business_id);
    }

    /** Money went out of the business ("given") or came in ("taken"). */
    public function isTaken(): bool
    {
        return LoanSettings::isTaken($this->loan_kind);
    }

    public function hasCropTerms(): bool
    {
        return LoanSettings::hasCrop($this->loan_kind);
    }

    public function isDadan(): bool
    {
        return in_array($this->loan_kind, ['dadan_taken', 'dadan_given'], true);
    }

    /** Code of the loan account: 2100, 2110 or 1120 (BR-M13.05-01). Never chosen by the user. */
    public function accountCode(): string
    {
        return LoanSettings::accountCode($this->loan_kind);
    }

    public function hasPlan(): bool
    {
        return $this->plan_freq !== null && (int) $this->instalment_paisa > 0 && $this->first_due_on !== null;
    }

    /** The voucher type that adds to the loan (LR or LG) and the one that pays it down (LP or LC). */
    public function moreType(): string
    {
        return $this->isTaken() ? 'loan_received' : 'loan_given';
    }

    public function backType(): string
    {
        return $this->isTaken() ? 'loan_repayment' : 'loan_collected';
    }

    /** "LN-26-SRV0-0001 · গ্রাম সমিতি – ঋণ ১০/১২/২০২৬" for pickers. */
    public function optionLabel(): string
    {
        return $this->code.' · '.$this->name;
    }

    public function scopeOfKind(Builder $query, string|array $kinds): Builder
    {
        return $query->whereIn($this->qualifyColumn('loan_kind'), (array) $kinds);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), self::ACTIVE);
    }

    /** Search by number (Bangla digits too), name or party name. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        $digits = '%'.addcslashes(mb_strtolower(strtr($term, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'])), '%_\\').'%';

        // Batch 32: names of loans of a home are encrypted; the few there are looked through here.
        $home = \App\Support\Access\CurrentBusiness::get();
        $hidden = \App\Modules\Home\Support\Home::isPrivate($home)
            ? self::query()->withoutGlobalScope('business')->where('business_id', $home->getKey())->get(['id', 'business_id', 'name'])->filter(fn (self $l) => str_contains(mb_strtolower((string) $l->name), mb_strtolower($term)))->modelKeys() : null;

        return $query->where(function (Builder $q) use ($like, $digits, $hidden) {
            $q->whereRaw('lower(loans.code) like ?', [$digits])
                ->when($hidden === null, fn (Builder $n) => $n->orWhereRaw('lower(loans.name) like ?', [$like]), fn (Builder $n) => $n->orWhereIn('loans.id', $hidden))
                ->orWhereHas('party', fn (Builder $p) => $p->whereRaw('lower(name) like ?', [$like]));
        });
    }

    public function auditType(): string
    {
        return 'loan';
    }

    public function auditLabel(): string
    {
        // Who borrowed from an association is private (batch 30), and who lent to or borrowed from a home (batch 32).
        return $this->isMemberLoan() || $this->isDadon() || $this->isAtHome() ? $this->code : $this->optionLabel();
    }
}
