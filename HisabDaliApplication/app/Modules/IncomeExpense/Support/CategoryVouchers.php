<?php

namespace App\Modules\IncomeExpense\Support;

use App\Models\Account;
use App\Models\Activity;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Operation;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\Works;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M13.03 Income and expense vouchers (SRS R1 Part 4b M13.03): record,
 * list, totals by category. Every voucher is made by the universal voucher
 * engine (App\Modules\Vouchers\Support\Vouchers::create), which numbers it,
 * runs ExpenseType / IncomeType::check and posts their ledger lines in one
 * transaction. In the same transaction this adds the party's role when a
 * due is posted (FR-M13.03-04).
 */
final class CategoryVouchers
{
    public const TYPES = ['expense', 'income'];

    /**
     * Record one voucher.
     *
     * $input: voucher_date, party_id, operation_id, asset_id, activity_id,
     * receipt_no, notes, lines (account_id, amount_paisa, description,
     * operation_id, asset_id), payments (account_id, amount_paisa). $channel Posting::SYNC for an entry of
     * a phone (batch 21): one dated in a closed period is then posted late instead of refused.
     */
    public static function record(Business $business, string $type, array $input, ?string $userId, string $origin = 'web', ?string $channel = null): Voucher
    {
        [$header, $lines] = self::build($type, $input);

        return DB::transaction(function () use ($business, $type, $header, $lines, $userId, $origin, $channel) {
            $voucher = Vouchers::create($business, $type, $header, $lines, $userId, $origin, $channel);

            if ((int) $voucher->total_paisa > (int) $voucher->paid_paisa && $voucher->party_id) {
                self::giveRole((string) $voucher->party_id, (string) IncomeExpenseSettings::get('due_role.'.$type));
            }

            return $voucher;
        });
    }

    /**
     * Header and lines for the engine from the input of record(); apart since batch 32, so that a correction (Vouchers::correct) is built the same way.
     *
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    public static function build(string $type, array $input): array
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("Not an income or expense type: {$type}");
        }

        $lines = [];

        foreach ($input['lines'] ?? [] as $line) {
            $lines[] = [
                'line_kind' => 'account',
                'account_id' => (string) $line['account_id'],
                'amount_paisa' => (int) $line['amount_paisa'],
                'description' => ($line['description'] ?? '') !== '' ? $line['description'] : null,
                'operation_id' => ($line['operation_id'] ?? '') !== '' ? $line['operation_id'] : null,
                'asset_id' => ($line['asset_id'] ?? '') !== '' ? $line['asset_id'] : null,
                'side' => $type === 'expense' ? 'debit' : 'credit',
            ];
        }

        foreach ($input['payments'] ?? [] as $payment) {
            $lines[] = [
                'line_kind' => 'payment',
                'account_id' => (string) $payment['account_id'],
                'amount_paisa' => (int) $payment['amount_paisa'],
                'side' => $type === 'expense' ? 'credit' : 'debit',
            ];
        }

        $meta = array_filter([
            'receipt_no' => ($input['receipt_no'] ?? '') !== '' ? (string) $input['receipt_no'] : null,
            // The optional link to a farm activity (not the M07.04 activity_id that locks a voucher).
            'linked_activity_id' => ($input['activity_id'] ?? '') !== '' ? (string) $input['activity_id'] : null,
            // Batch 30 (M48.04): the button of the page of a mosque's costs it was written with.
            'mosque_cost' => $input['mosque_cost'] ?? null,
            // Batch 31 (M50.03): the same for the costs of a building.
            'flat_cost' => $input['flat_cost'] ?? null,
            // Batch 31 (M50.04, M51.03): and for the costs of a big repair, a project or an event.
            'work_cost' => $input['work_cost'] ?? null,
            // Batch 34 (M55.06): the button of the page of a landlord's costs.
            'rent_cost' => $input['rent_cost'] ?? null,
            // Batch 37 (M61.05): the button of the page of costs of a rice mill or cold storage, and which of the two it is for.
            'mill_cost' => $input['mill_cost'] ?? null,
            // Batch 42 (M70.04): the button of the page of costs of a factory, and whether it is for one production order or the whole factory.
            'factory_cost' => $input['factory_cost'] ?? null,
            // Batch 38 (M64.03): the delivery to a site whose vehicle was paid (id of site_deliveries).
            'site_hire' => $input['site_hire'] ?? null,
            // Batch 38 (M63.04): what was put into one used phone.
            'used_phone' => $input['used_phone'] ?? null,
            // Batch 41 (M69.05): the stay whose online agent this commission is for.
            'hotel_agent_stay' => $input['hotel_agent_stay'] ?? null,
            // Batch 42 (M72.02): the button of the page of costs of a brick kiln, the round it is for, and how much was bought.
            'brick_cost' => $input['brick_cost'] ?? null,
            // Batch 43 (M73.05): the button of the page of costs of a school or madrasa.
            'school_cost' => $input['school_cost'] ?? null,
            // Batch 44 (M74.05): the button of the page of costs of a coaching centre.
            'coaching_cost' => $input['coaching_cost'] ?? null,
            // Batch 47 (M85.01): the lease of a pond and the day it was due on.
            'fish_lease' => $input['fish_lease'] ?? null,
            // Batch 47 (M85.03): the button of the page of costs of ponds.
            'fish_cost' => $input['fish_cost'] ?? null,
            // Batch 35 (M58.04): one cost of several animals, a line for each (Livestock\Support\Records::writeMany).
            'herd' => $input['herd'] ?? null,
        ]);

        $header = [
            'voucher_date' => $input['voucher_date'],
            'party_id' => ($input['party_id'] ?? '') !== '' ? $input['party_id'] : null,
            'operation_id' => ($input['operation_id'] ?? '') !== '' ? $input['operation_id'] : null,
            'asset_id' => ($input['asset_id'] ?? '') !== '' ? $input['asset_id'] : null,
            'discount_paisa' => 0,
            'notes' => ($input['notes'] ?? '') !== '' ? $input['notes'] : null,
            'meta' => $meta,
            // Batch 23 (M81.11): a form sent twice gives the first voucher back.
            'client_uuid' => ($input['client_uuid'] ?? '') !== '' ? $input['client_uuid'] : null,
            // Batch 30 (M48.05): the fund of a mosque, when the caller names it (null = the general one); else the engine reads the form.
            ...(array_key_exists('fund_id', $input) ? ['fund_id' => $input['fund_id']] : []),
        ];

        return [$header, $lines];
    }

    /** FR-M13.03-04: the party gets supplier (expense) or customer (income) if it lacks it. */
    public static function giveRole(string $partyId, string $role): void
    {
        $party = Party::withoutGlobalScope('business')->with('roles')->find($partyId);

        if ($party && ! in_array($role, $party->roleKeys(), true)) {
            $party->roles()->firstOrCreate(['role_key' => $role]);
        }
    }

    /** The list query of one type with the page's filters (FR-M13.03-15). */
    public static function query(string $type, array $filters): Builder
    {
        $query = Voucher::query()->where('voucher_type', $type);

        if (! empty($filters['from'])) {
            $query->where('voucher_date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->where('voucher_date', '<=', $filters['to']);
        }
        foreach (['party_id', 'operation_id', 'asset_id'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }
        // Batch 51: whose commission it is cannot be found by looking for the person, the booking or the words either.
        if (! empty($filters['party_id']) || ! empty($filters['operation_id']) || ! empty($filters['q'])) {
            foreach (\App\Modules\Payroll\Support\SalaryVeil::marks() as $mark) {
                $query->whereRaw("meta->>'{$mark}' is null");
            }
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['account_id'])) {
            $query->whereIn('id', VoucherLine::withoutGlobalScope('business')->select('voucher_id')
                ->where('line_kind', 'account')->where('account_id', $filters['account_id']));
        }
        if (! empty($filters['payment_account_id'])) {
            $query->whereIn('id', VoucherLine::withoutGlobalScope('business')->select('voucher_id')
                ->where('line_kind', 'payment')->where('account_id', $filters['payment_account_id']));
        }
        if (! empty($filters['q'])) {
            $like = '%'.addcslashes(mb_strtolower((string) $filters['q']), '%_\\').'%';
            // Batch 32: notes of a home are encrypted; they are looked through here.
            $hidden = \App\Modules\Home\Support\HomeWords::found(\App\Support\Access\CurrentBusiness::id(), (string) $filters['q']);
            $query->where(fn (Builder $q) => $q->whereRaw('lower("number") like ?', [$like])
                ->when($hidden === null, fn (Builder $n) => $n->orWhereRaw('lower(coalesce("notes", \'\')) like ?', [$like]), fn (Builder $n) => $n->orWhereIn('id', $hidden)));
        }

        return $query;
    }

    /**
     * Totals of the filter (posted vouchers only): total, paid, due, and the
     * amount per category (FR-M13.03-15).
     *
     * @return array{total: int, paid: int, due: int, count: int, by_account: list<array{account: Account, amount: int}>}
     */
    public static function totals(Builder $filtered): array
    {
        $posted = (clone $filtered)->where('status', 'posted');
        $sums = (clone $posted)->toBase()->selectRaw('COUNT(*) AS n, COALESCE(SUM(total_paisa), 0) AS t, COALESCE(SUM(paid_paisa), 0) AS p')->first();

        $byAccount = VoucherLine::withoutGlobalScope('business')
            ->whereIn('voucher_id', (clone $posted)->select('id'))
            ->where('line_kind', 'account')
            ->groupBy('account_id')
            ->selectRaw('account_id, COALESCE(SUM(amount_paisa), 0) AS amount')
            ->orderByDesc('amount')
            ->get();

        $accounts = Account::withoutGlobalScope('business')->whereIn('id', $byAccount->pluck('account_id')->all())->get()->keyBy(fn ($a) => (string) $a->id);

        return [
            'count' => (int) ($sums->n ?? 0),
            'total' => (int) ($sums->t ?? 0),
            'paid' => (int) ($sums->p ?? 0),
            'due' => (int) ($sums->t ?? 0) - (int) ($sums->p ?? 0),
            'by_account' => $byAccount->map(fn ($r) => ['account' => $accounts->get((string) $r->account_id), 'amount' => (int) $r->amount])
                ->filter(fn ($r) => $r['account'] !== null)->values()->all(),
        ];
    }

    /** Category names on each voucher of a page: voucher id => "সেচ, পরিবহন". */
    public static function categoryNames(iterable $vouchers): array
    {
        $ids = collect($vouchers)->map(fn ($v) => (string) $v->getKey())->all();

        if ($ids === []) {
            return [];
        }

        $lines = VoucherLine::withoutGlobalScope('business')->whereIn('voucher_id', $ids)->where('line_kind', 'account')
            ->orderBy('line_no')->get(['voucher_id', 'account_id']);
        $accounts = Account::withoutGlobalScope('business')->whereIn('id', $lines->pluck('account_id')->unique()->all())->get()->keyBy(fn ($a) => (string) $a->id);

        return $lines->groupBy(fn ($l) => (string) $l->voucher_id)
            ->map(fn ($group) => $group->map(fn ($l) => $accounts->get((string) $l->account_id)?->label())->filter()->unique()->implode(', '))
            ->all();
    }

    /** Category picker: the active is_category accounts of the type, template order then name, minus the never-offered codes. */
    public static function categoryOptions(string $type): array
    {
        $never = IncomeExpenseSettings::codes('not_offered.'.$type);

        return Account::query()->pickable()->headings($type)
            ->whereNotIn('code', $never)
            ->get()
            ->mapWithKeys(fn (Account $a) => [(string) $a->id => $a->optionLabel()])
            ->all();
    }

    /** Codes of the categories that show a hint, by hint key (BR-M13.03-02). */
    public static function hintCodes(): array
    {
        return array_map(fn ($codes) => array_values(array_map('strval', (array) $codes)), (array) IncomeExpenseSettings::get('hints'));
    }

    /** Recent activities for the optional link: id => "সেচ · 09-12-2026 · CC-…". */
    public static function activityOptions(): array
    {
        $since = Carbon::now('Asia/Dhaka')->subDays((int) IncomeExpenseSettings::get('activity_days'))->toDateString();

        return Activity::query()->with('operation')
            ->where('status', Activity::DONE)
            ->whereNotIn('activity_type', Activity::OWN_PAGES)
            ->where('done_on', '>=', $since)
            ->orderByDesc('done_on')
            ->limit((int) IncomeExpenseSettings::get('activity_options_max'))
            ->get()
            ->mapWithKeys(fn (Activity $a) => [(string) $a->getKey() => implode(' · ', array_filter([
                __('activities.types.'.$a->activity_type),
                \App\Support\Display::date($a->done_on),
                $a->operation?->code,
            ]))])
            ->all();
    }

    /** Pickers of the form and the filters. */
    public static function pickers(string $type, mixed $keepOperation = null, mixed $keepAsset = null): array
    {
        // A closed cycle stays in the list only when asked for, so the type can say why it is refused.
        $keepOperation = is_string($keepOperation) && \Illuminate\Support\Str::isUuid($keepOperation) ? $keepOperation : null;

        // It comes from a form or an address: a site or project the member may not see is not kept (batch 29).
        if ($keepOperation !== null && ! Operation::query()->whereKey($keepOperation)->tap(fn ($q) => \App\Modules\ConProjects\Support\OwnSites::operations($q, (string) \App\Support\Access\CurrentBusiness::id()))->tap(fn ($q) => \App\Modules\FreeProjects\Support\Projects::operations($q))->exists()) {
            $keepOperation = null;
        }

        return [
            'categories' => self::categoryOptions($type),
            'payments' => \App\Modules\Cashbook\Support\MoneyAccounts::options(),
            'parties' => Party::query()->pickable()->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => $n])->all(),
            // Batch 25 (M30.02): wages, electricity and the like of a flock or a pond too.
            // Batch 28 (M45.02): the projects of a contractor (the page of costs of sites uses the same writer).
            'operations' => Operation::options(Operation::CROP_CYCLE, $keepOperation) + \App\Modules\LivestockBooks\Support\Books::operationOptions($type === 'expense', $keepOperation) + Operation::options(Operation::PROJECT, $keepOperation)
                // Batch 29 (M47): the projects of a freelancer.
                + Operation::options(Operation::FREELANCE, $keepOperation)
                // Batch 30 (M48.04): building and repair of a mosque.
                + Operation::options(Operation::MOSQUE, $keepOperation)
                // Batch 31 (M50.04, M51.03).
                + Operation::options(Operation::BUILDING_WORK, $keepOperation) + Operation::options(Operation::PROGRAM, $keepOperation)
                // Batch 29 (M46.05): what else a printing job cost.
                + Operation::options(Operation::PRESS_JOB, $keepOperation)
                // Batch 42 (M71.01): what else an order for furniture cost.
                + self::furnitureOrders($keepOperation)
                // Batch 47 (M84.03): what else a job of a garage cost.
                + Operation::options(Operation::GARAGE_JOB, $keepOperation)
                // Batch 45 (M76.04): the chambers of a doctor who has several.
                + \App\Modules\ChamberPlaces\Support\Places::operationOptions($keepOperation),
            // Batch 51: an animal that was sold not long ago too, for a bill of the doctor that came later.
            'assets' => Asset::options() + ($type === 'expense' ? \App\Modules\LivestockBooks\Support\Books::goneOptions(is_string($keepAsset) && \Illuminate\Support\Str::isUuid($keepAsset) ? $keepAsset : null) : []),
            'activities' => self::activityOptions(),
        ];
    }

    /** Open orders of a furniture workshop, never a quote; one that is over only when it is asked for. @return array<string, string> operation id => label */
    private static function furnitureOrders(?string $keep): array
    {
        $business = \App\Support\Access\CurrentBusiness::get();

        if ($business === null || ! \App\Modules\Reports\Support\ModuleSwitch::on($business, 'M71') || ! \App\Support\Access\Access::allows('commerce.furniture.order.view')) {
            return [];
        }

        $kept = Works::find($business, Trades::FURNITURE, $keep);

        return Works::options($business, Trades::FURNITURE) + ($kept === null ? [] : [(string) $kept->getKey() => $kept->optionLabel()]);
    }

    /**
     * A cost was put right on the common page of expenses: the mark of the page it was written on (which button it was, what it is for)
     * stays with it while the operation and the headings are the same. Called by Vouchers::correct(). Batch 42.
     */
    public static function keepMark(string $key, Voucher $old, Voucher $new): void
    {
        $mark = $old->voucher_type === 'expense' ? $old->metaValue($key) : null;

        if (! is_array($mark) || $new->metaValue($key) !== null || (string) $old->operation_id !== (string) $new->operation_id) {
            return;
        }

        $headings = fn (Voucher $v) => VoucherLine::query()->withoutGlobalScope('business')->where('voucher_id', $v->getKey())->where('line_kind', VoucherLine::ACCOUNT)->pluck('account_id')->map(strval(...))->unique()->sort()->values()->all();
        $headings($old) === $headings($new) && $new->forceFill(['meta' => (array) $new->meta + [$key => $mark]])->save();
    }
}
