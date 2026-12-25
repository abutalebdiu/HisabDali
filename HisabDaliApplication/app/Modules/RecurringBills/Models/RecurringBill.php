<?php

namespace App\Modules\RecurringBills\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Support\Sync\HasClientId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M13.13 A recurring bill template (SRS R1 Part 7 §7.4, PG-A70). Generated
 * by "php artisan hisab:crud recurring_bills", then hand-edited: money in
 * paisa, runs, search over the party name too, active scope. Saved only
 * through App\Modules\RecurringBills\Support\Bills.
 */
class RecurringBill extends Model
{
    use BelongsToBusiness;
    use HasClientId;
    use HasUuids;

    public const KINDS = ['rent', 'electricity', 'gas', 'water', 'internet', 'mobile', 'service_charge', 'school', 'instalment', 'card', 'other']; // school, instalment, card: batch 34 (M56.01)

    public const FREQUENCIES = ['monthly', 'quarterly', 'yearly', 'every_n_days'];

    public const AMOUNT_KINDS = ['fixed', 'variable'];

    public const AUTO_CREATE = ['draft', 'payable'];

    protected $table = 'recurring_bills';

    /** Everything is set by the Bills service. */
    protected $guarded = ['id'];

    protected $attributes = [
        'bill_kind' => 'rent',
        'frequency' => 'monthly',
        'amount_kind' => 'fixed',
        'auto_create' => 'draft',
        'active' => true,
        'version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'interval_days' => 'integer',
            'day_of_month' => 'integer',
            'month_of_year' => 'integer',
            'amount_paisa' => 'integer',
            'estimated_paisa' => 'integer',
            'due_after_days' => 'integer',
            'remind_before_days' => 'integer',
            'ahead_days' => 'integer',
            'active' => 'boolean',
            'version' => 'integer',
        ];
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id')->withoutGlobalScope('business');
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payment_account_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(RecurringBillRun::class, 'recurring_bill_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isFixed(): bool
    {
        return $this->amount_kind === 'fixed';
    }

    public function isPayable(): bool
    {
        return $this->auto_create === 'payable';
    }

    /** The amount a new run starts with: the fixed amount, or null for a variable bill. */
    public function runAmount(): ?int
    {
        return $this->isFixed() ? (int) $this->amount_paisa : null;
    }

    /** "দোকান ভাড়া · ভাড়া" for pickers. */
    public function optionLabel(): string
    {
        return $this->name.' · '.__('recurring_bills.options.bill_kind.'.$this->bill_kind);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('active'), true);
    }

    /** Text search over the bill name and the party name. Bangla and English text both match. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->whereRaw('lower(recurring_bills.name) like ?', [$like])
                ->orWhereHas('party', fn (Builder $p) => $p->whereRaw('lower(name) like ?', [$like]));
        });
    }

    public function auditType(): string
    {
        return 'recurring_bill';
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
