<?php

namespace App\Modules\IncomeExpense\Support\Types;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Operation;
use App\Models\Voucher;
use App\Modules\IncomeExpense\Support\IncomeExpenseSettings;
use App\Modules\Operations\Support\OperationSettings;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M13.03 What the expense (EX) and income (IN) voucher types share
 * (SRS R1 Part 4b FR-M13.03-01 to -08, BR-M13.03-01, -03).
 *
 * A voucher holds 1–20 account lines (categories, খাত) and 0–3 payment
 * lines; no item, charge or set-off lines and no discount. What is left
 * unpaid (total − paid) is a due with the voucher's party, on 2010 for an
 * expense and 1100 for an income.
 *
 * Posting (expense.v1 / income.v1, generalised): each category line on its
 * side with its crop cycle and asset (the header's when the line has
 * none; the cycle's plot when no asset is given, FR-M13.11-10 stand-in);
 * each payment line on the other side; the due line with the party.
 * Payment and due lines carry no cycle and no asset (FR-M13.03-07). Lines
 * of the same account and dimensions are summed.
 */
abstract class CategoryVoucherType extends BaseVoucherType
{
    /** expense or income: the account_type of the categories. */
    abstract protected function categoryType(): string;

    /** The side the category lines go to. */
    abstract protected function categorySide(): string;

    public function key(): string
    {
        return $this->categoryType();
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $type = $this->categoryType();
        $businessId = (string) $voucher->business_id;
        $categories = $lines->filter(fn ($l) => data_get($l, 'line_kind') === 'account')->values();
        $payments = $lines->filter(fn ($l) => data_get($l, 'line_kind') === 'payment')->values();

        if ($lines->contains(fn ($l) => ! in_array(data_get($l, 'line_kind'), ['account', 'payment'], true))) {
            throw new VoucherException('line_kind_not_allowed', __('income_expense.errors.line_kind'));
        }

        $max = max((int) IncomeExpenseSettings::get('max_lines'), (int) data_get($voucher->meta, 'herd', 0));
        if ($categories->isEmpty()) {
            throw new VoucherException('lines_required', __('income_expense.errors.no_lines'));
        }
        if ($categories->count() > $max) {
            throw new VoucherException('lines_max', __('income_expense.lines_max', ['max' => $max]));
        }
        if ($payments->count() > (int) IncomeExpenseSettings::get('max_payments')) {
            throw new VoucherException('payments_max', __('income_expense.errors.payments_max', ['max' => IncomeExpenseSettings::get('max_payments')]));
        }
        if ((int) $voucher->discount_paisa !== 0) {
            throw new VoucherException('discount_not_allowed', __('income_expense.errors.no_discount'));
        }

        foreach ($lines as $line) {
            if ((int) data_get($line, 'amount_paisa') <= 0) {
                throw new VoucherException('amount_required', __('income_expense.errors.amount'));
            }
        }

        $total = (int) $categories->sum(fn ($l) => (int) data_get($l, 'amount_paisa'));
        $paid = (int) $payments->sum(fn ($l) => (int) data_get($l, 'amount_paisa'));

        if ($total > (int) IncomeExpenseSettings::get('max_total_paisa')) {
            throw new VoucherException('total_too_large', __('income_expense.errors.total_too_large'));
        }
        if ($paid > $total) {
            throw new VoucherException('paid_over_total', __('income_expense.paid_over_total', ['total' => \App\Modules\Ledger\Support\Money::show($total)]));
        }

        $accounts = Account::withoutGlobalScope('business')->where('business_id', $businessId)
            ->whereIn('id', $lines->map(fn ($l) => (string) data_get($l, 'account_id'))->filter()->unique()->values()->all())
            ->get()->keyBy(fn ($a) => (string) $a->id);
        $notOffered = IncomeExpenseSettings::codes('not_offered.'.$type);

        foreach ($categories as $line) {
            $account = $accounts->get((string) data_get($line, 'account_id'));
            if (! $account || ! $account->is_category || $account->account_type !== $type || ! $account->isActive() || in_array($account->code, $notOffered, true)) {
                throw new VoucherException('category_wrong_type', __('income_expense.category_wrong_type', ['account' => $account?->label() ?? '—']));
            }
        }

        foreach ($payments as $line) {
            $account = $accounts->get((string) data_get($line, 'account_id'));
            if (! $account || ! $account->is_payment_account || ! $account->isActive()) {
                throw new VoucherException('not_payment_account', __('income_expense.errors.not_payment_account'));
            }
        }

        if ($total - $paid > 0) {
            $party = $voucher->party_id ? Party::withoutGlobalScope('business')->where('business_id', $businessId)->find($voucher->party_id) : null;
            if (! $party) {
                throw new VoucherException('due_needs_party', __('income_expense.due_needs_party'));
            }
        }

        $online = (string) ($voucher->origin ?? 'web') !== 'app';
        $this->checkTags($businessId, $voucher->operation_id, $voucher->asset_id, $online);

        foreach ($categories as $line) {
            $op = data_get($line, 'operation_id') ?: $voucher->operation_id;
            $asset = data_get($line, 'asset_id') ?: $voucher->asset_id;
            if (data_get($line, 'operation_id') || data_get($line, 'asset_id')) {
                $this->checkTags($businessId, $op, $asset, $online);
            }
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $categorySide = $this->categorySide();
        $otherSide = $categorySide === 'debit' ? 'credit' : 'debit';
        $plots = $this->plotsOf((string) $voucher->business_id, $lines, $voucher->operation_id);
        $rows = [];

        foreach ($lines->filter(fn ($l) => data_get($l, 'line_kind') === 'account') as $line) {
            $op = data_get($line, 'operation_id') ?: $voucher->operation_id;
            $asset = data_get($line, 'asset_id') ?: $voucher->asset_id;
            // FR-M13.11-10 stand-in: the cycle's plot when no asset was given.
            $asset = $asset ?: ($op ? ($plots[(string) $op] ?? null) : null);
            $this->add($rows, (string) data_get($line, 'account_id'), $categorySide, (int) data_get($line, 'amount_paisa'), null, $op ? (string) $op : null, $asset ? (string) $asset : null);
        }

        $paid = 0;
        foreach ($lines->filter(fn ($l) => data_get($l, 'line_kind') === 'payment') as $line) {
            $amount = (int) data_get($line, 'amount_paisa');
            $paid += $amount;
            $this->add($rows, (string) data_get($line, 'account_id'), $otherSide, $amount, null, null, null);
        }

        $total = (int) $lines->filter(fn ($l) => data_get($l, 'line_kind') === 'account')->sum(fn ($l) => (int) data_get($l, 'amount_paisa'));
        if ($total - $paid > 0) {
            $due = (string) IncomeExpenseSettings::get('due_account.'.$this->categoryType());
            $dueId = Account::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('code', $due)->value('id');
            $this->add($rows, $dueId ? (string) $dueId : $due, $otherSide, $total - $paid, (string) $voucher->party_id, null, null);
        }

        return array_values($rows);
    }

    /** Add a ledger row, summing one account with the same dimensions (BR-M13.03-03). */
    private function add(array &$rows, string $account, string $side, int $amount, ?string $party, ?string $operation, ?string $asset): void
    {
        $key = implode('|', [$account, $side, $party, $operation, $asset]);

        if (isset($rows[$key])) {
            $rows[$key][$side] += $amount;

            return;
        }

        $rows[$key] = ['account' => $account, $side => $amount, 'party_id' => $party, 'operation_id' => $operation, 'asset_id' => $asset];
    }

    /** Plot (asset) of each crop cycle on the voucher. */
    private function plotsOf(string $businessId, Collection $lines, ?string $headerOperation): array
    {
        $ids = $lines->map(fn ($l) => data_get($l, 'operation_id'))->push($headerOperation)->filter()->map(fn ($id) => (string) $id)->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        return Operation::withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('id', $ids)
            ->pluck('asset_id', 'id')->mapWithKeys(fn ($asset, $id) => [(string) $id => $asset ? (string) $asset : null])->all();
    }

    /** A cycle and an asset of the business; online a closed cycle and an archived asset are refused; with a cycle only a machine (FR-M13.03-05, -06). */
    private function checkTags(string $businessId, ?string $operationId, ?string $assetId, bool $online): void
    {
        if ($operationId) {
            $op = Operation::withoutGlobalScope('business')->where('business_id', $businessId)->find($operationId);
            if (! $op) {
                throw new VoucherException('operation_not_found', __('income_expense.errors.operation_not_found'));
            }
            // Batch 23 (M81.11), 24 (M39): the cost of a service job, a rental or a trip is often written after it is over; so is that of a contractor's project (batch 28) and of an event (batch 40) or things lent (batch 41) or a production order or a season of a brick kiln (batch 42).
            if ($online && ! in_array($op->operation_type, ['job_card', Operation::RENTAL, Operation::TRIP, Operation::PROJECT, Operation::FREELANCE, Operation::PRESS_JOB, Operation::MOSQUE, Operation::BUILDING_WORK, Operation::PROGRAM, Operation::EVENT_BOOKING, Operation::GEAR_HIRE, Operation::HOTEL_STAY, Operation::FURNITURE_ORDER, Operation::FACTORY_ORDER, Operation::BRICK_SEASON], true) && in_array($op->status, OperationSettings::finalStatuses(), true)) {
                // Batch 48 (M85.03, M85.05): a bill for the pump or the net of a fish cycle, or the gas of a round of a hatchery, comes after the last fish. A cost only: fish, stock and income stay shut.
                // Batch 51 (M57): so does that of the feed, the medicine or the doctor of a flock.
                if (! in_array($op->operation_type, [Operation::FISH_CYCLE, Operation::HATCH_RUN, Operation::FLOCK], true) || $op->status !== 'completed' || $this->categoryType() !== 'expense') {
                    throw new VoucherException('operation_closed', __('income_expense.errors.operation_closed', ['cycle' => $op->optionLabel()]));
                }
            }
        }

        if ($assetId) {
            $asset = Asset::withoutGlobalScope('business')->where('business_id', $businessId)->find($assetId);
            if (! $asset) {
                throw new VoucherException('asset_not_found', __('income_expense.errors.asset_not_found'));
            }
            // Batch 51: the doctor's bill of a cow that was sold meanwhile is her cost.
            $gone = $asset->asset_type === 'animal' && $this->categoryType() === 'expense' && in_array($asset->status, [Asset::SOLD, Asset::RETIRED], true);
            if ($online && ! $asset->isActive() && ! $gone) {
                throw new VoucherException('asset_not_active', __('income_expense.errors.asset_not_active'));
            }
            if ($operationId && ! in_array($asset->asset_type, IncomeExpenseSettings::codes('machine_types'), true)) {
                throw new VoucherException('asset_conflicts_cycle', __('income_expense.asset_from_cycle'));
            }
        }
    }
}
