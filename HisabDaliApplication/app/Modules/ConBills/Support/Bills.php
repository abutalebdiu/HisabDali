<?php

namespace App\Modules\ConBills\Support;

use App\Models\Business;
use App\Modules\ConBills\Models\ConBill;
use App\Modules\ConBills\Models\ConBillLine;
use App\Modules\ConBills\Models\ConBillPayment;
use App\Modules\ConBills\Models\ConDeduction;
use App\Modules\ConBills\Models\ConMoneyEntry;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Ledger\Support\Money;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M45.05 Running bills of a project, the only writer of con_bills:
 *
 *     draft ─▶ sent ─▶ certified        (the client's engineer passed it: voucher con_bill)
 *     draft, sent ─▶ cancelled          (only the last one; its number is free again)
 *     certified ─▶ sent                 (the voucher was taken back: BillKeeper)
 *
 * The bills of a project follow each other: they are passed in their order
 * and taken back the other way round, so "all work so far" always holds.
 * Whatever was typed (all work so far, or the work of this bill), the other
 * is worked out here from the bills before. The project is locked first.
 * Added by hand (batch 28).
 */
final class Bills
{
    /**
     * How the money of a project stands, from the ledger by its operation
     * (received, vat and tax from the vouchers that stand), in paisa.
     *
     * @return array{billed: int, received: int, due: int, retention: int, security: int, advance_left: int, vat: int, tax: int}
     */
    public static function figures(ConProject $project): array
    {
        return self::figuresMany([$project])[(string) $project->getKey()];
    }

    /** The same for many projects of one business with three queries. @param iterable<ConProject> $projects @return array<string, array<string, int>> by project id */
    public static function figuresMany(iterable $projects): array
    {
        $projects = collect($projects);

        if ($projects->isEmpty()) {
            return [];
        }

        $books = ConBooks::balances((string) $projects->first()->business_id, $projects->map(fn (ConProject $p) => (string) $p->operation_id)->unique()->values()->all());
        $ids = $projects->map(fn (ConProject $p) => (string) $p->getKey())->all();
        $received = ConMoneyEntry::query()->withoutGlobalScope('business')->standing()->whereIn('project_id', $ids)->whereIn('kind', ['bill', 'advance', 'retention', ConMoneyEntry::ADVANCE_BACK])->groupBy('project_id')->selectRaw("project_id, SUM(CASE WHEN kind = 'advance_back' THEN -cash_paisa ELSE cash_paisa END) AS n")->pluck('n', 'project_id');
        $taken = ConDeduction::query()->withoutGlobalScope('business')->standing()->whereIn('project_id', $ids)->groupBy('project_id', 'kind')->selectRaw('project_id, kind, SUM(amount_paisa) AS n')->get();
        $out = [];

        foreach ($projects as $project) {
            $id = (string) $project->getKey();
            $of = $books[(string) $project->operation_id] ?? [];
            $cut = fn (string $kind) => (int) $taken->where('project_id', $id)->where('kind', $kind)->sum('n');
            $out[$id] = [
                'billed' => -($of[ConBooks::BILLED] ?? 0), 'received' => (int) ($received[$id] ?? 0), 'due' => $of[ConBooks::DUE] ?? 0, 'retention' => $of[ConBooks::RETENTION] ?? 0,
                'security' => $of[ConBooks::SECURITY] ?? 0, 'advance_left' => -($of[ConBooks::ADVANCE] ?? 0), 'vat' => $cut('vat'), 'tax' => $cut('tax'),
            ];
        }

        return $out;
    }

    /**
     * What each bill is worth: before it, itself, and all work with it. A
     * passed bill counts with what was passed, the others with the claim.
     *
     * @param  list<string>  $projectIds
     * @return array<string, array{before: int, this: int, upto: int}> by bill id
     */
    public static function worths(array $projectIds): array
    {
        $out = [];

        foreach (ConBill::query()->withoutGlobalScope('business')->whereIn('project_id', $projectIds)->where('state', '!=', ConBill::CANCELLED)->orderBy('no')->get(['id', 'project_id', 'no', 'basis', 'claim_paisa', 'certified_paisa'])->groupBy('project_id') as $bills) {
            $out += self::walk($bills);
        }

        return $out;
    }

    /** @param Collection<int, ConBill> $bills of one project in their order @return array<string, array{before: int, this: int, upto: int}> */
    private static function walk(Collection $bills): array
    {
        $before = 0;
        $out = [];

        foreach ($bills as $bill) {
            $work = $bill->certified_paisa ?? ($bill->basis === 'upto' ? $bill->claim_paisa - $before : $bill->claim_paisa);
            $out[(string) $bill->getKey()] = ['before' => $before, 'this' => $work, 'upto' => $before + $work];
            $before += $work;
        }

        return $out;
    }

    /** What is still to come of passed bills. @param iterable<ConBill> $bills @return array<string, int> by bill id */
    public static function dues(iterable $bills): array
    {
        $bills = collect($bills);
        $paid = ConBillPayment::query()->withoutGlobalScope('business')->whereIn('bill_id', $bills->map(fn (ConBill $b) => (string) $b->getKey())->all())->whereHas('entry', fn ($q) => $q->standing())
            ->groupBy('bill_id')->selectRaw('bill_id, SUM(amount_paisa) AS n')->pluck('n', 'bill_id');

        return $bills->mapWithKeys(fn (ConBill $b) => [(string) $b->getKey() => $b->payable() - (int) ($paid[(string) $b->getKey()] ?? 0)])->all();
    }

    /** The agreed share of a bill that is kept back, whole paisa. */
    public static function retentionOf(ConProject $project, int $amount): int
    {
        return intdiv($amount * (int) $project->retention_bp + 5000, 10000);
    }

    /** The number the next bill gets, or null after a final bill. */
    public static function nextNo(ConProject $project): ?int
    {
        $last = self::last($project);

        return $last?->is_final ? null : (int) $last?->no + 1;
    }

    /**
     * A new running bill.
     *
     * @param  array{form_key: string, billed_on: string, is_final?: bool, from_day?: ?string, to_day?: ?string, upto?: ?int, this?: ?int, lines?: list<array{what: string, quantity: string, unit: ?string, rate: int, amount: int}>, client_ref?: ?string, note?: ?string, over_ok?: bool}  $data
     *
     * @throws BillException closed, after_final, sum, differ, below_before, over_contract, period
     */
    public static function make(ConProject $project, array $data, string $userId): ConBill
    {
        return ConBooks::once($project, ConBill::class, $data['form_key'], function (ConProject $row) use ($data, $userId) {
            self::open($row);
            $no = self::nextNo($row) ?? throw new BillException('after_final');
            $bill = new ConBill;
            $bill->forceFill(['business_id' => $row->business_id, 'project_id' => $row->getKey(), 'no' => $no, 'state' => ConBill::DRAFT, 'form_key' => ConBooks::key($data['form_key']), 'created_by' => $userId]);
            self::fill($row, $bill, $data);
            self::audit($row, $bill, 'created');

            return $bill;
        });
    }

    /** @param array<string, mixed> $data as make() @throws BillException */
    public static function change(ConBill $bill, array $data): ConBill
    {
        return self::under($bill, function (ConBill $row, ConProject $project) use ($data) {
            self::open($project);
            self::editable($row);
            self::fill($project, $row, $data);
            self::audit($project, $row, 'updated');

            return $row;
        });
    }

    /** Given to the client. @throws BillException */
    public static function send(ConBill $bill, string $day): ConBill
    {
        return self::under($bill, function (ConBill $row, ConProject $project) use ($day) {
            if ($row->state === ConBill::SENT) {
                return $row;
            }

            self::editable($row);

            if ($day < $row->billed_on->toDateString()) {
                throw new BillException('sent_before', ['day' => Display::date($row->billed_on)], 'sent_on');
            }

            $row->forceFill(['state' => ConBill::SENT, 'sent_on' => $day])->save();
            self::audit($project, $row, 'sent');

            return $row;
        });
    }

    /** Written by mistake: the last bill only, so that no number is missing between two. @throws BillException */
    public static function cancel(ConBill $bill, string $reason): ConBill
    {
        return self::under($bill, function (ConBill $row, ConProject $project) use ($reason) {
            if ($row->state === ConBill::CANCELLED) {
                return $row;
            }

            self::editable($row);
            self::last($project)?->is($row) || throw new BillException('not_last', [], 'reason');
            $row->forceFill(['state' => ConBill::CANCELLED])->save();
            self::audit($project, $row, 'cancelled', $reason);

            return $row;
        });
    }

    /**
     * The client's engineer passed the bill, in full or less: it goes into
     * the books.
     *
     * @param  array{day: string, upto?: ?int, this?: ?int, retention: ?int, advance: int, other: int, other_words?: ?string, over_ok?: bool}  $data  retention null: the agreed percent
     *
     * @throws BillException earlier_first, day_before, advance_more, too_much, other_words, over_contract …
     */
    public static function certify(ConBill $bill, array $data, string $userId): ConBill
    {
        return self::under($bill, function (ConBill $row, ConProject $project, Business $business) use ($data, $userId) {
            self::open($project);
            self::editable($row);
            $earlier = ConBill::query()->withoutGlobalScope('business')->where('project_id', $project->getKey())->where('no', '<', $row->no)->whereIn('state', [ConBill::DRAFT, ConBill::SENT])->orderBy('no')->first();
            $earlier === null || throw new BillException('earlier_first', ['bill' => $earlier->label()]);

            if ($data['day'] < $row->billed_on->toDateString()) {
                throw new BillException('day_before', ['day' => Display::date($row->billed_on)], 'day');
            }

            $worth = self::worths([(string) $project->getKey()])[(string) $row->getKey()];
            $gross = ($data['upto'] ?? null) === null && ($data['this'] ?? null) === null ? $worth['this'] : self::thisOf($worth['before'], $data['upto'] ?? null, $data['this'] ?? null);
            // Typed as "all work so far" and now not more than what was passed before it.
            $gross > 0 || throw new BillException('below_before', ['amount' => Money::show($worth['before'])], 'upto');
            self::within($project, $worth['before'] + $gross, (bool) ($data['over_ok'] ?? false));
            $retention = $data['retention'] ?? self::retentionOf($project, $gross);
            $words = trim((string) ($data['other_words'] ?? ''));
            $left = -ConBooks::balance($project, ConBooks::ADVANCE);

            $data['advance'] <= $left || throw new BillException('advance_more', ['amount' => Money::show(max(0, $left))], 'advance');
            $data['other'] === 0 || $words !== '' || throw new BillException('other_words', [], 'other_words');
            $due = $gross - $retention - $data['advance'] - $data['other'];
            $due >= 0 || throw new BillException('too_much', ['amount' => Money::show($gross)], 'retention');

            $note = $row->label('bn');
            $lines = array_values(array_filter([
                $due > 0 ? ConBooks::line($business, ConBooks::DUE, 'debit', $due) : null,
                $retention > 0 ? ConBooks::line($business, ConBooks::RETENTION, 'debit', $retention) : null,
                $data['advance'] > 0 ? ConBooks::line($business, ConBooks::ADVANCE, 'debit', $data['advance']) : null,
                $data['other'] > 0 ? ConBooks::line($business, ConBooks::OTHER, 'debit', $data['other'], $words) : null,
                ConBooks::line($business, ConBooks::BILLED, 'credit', $gross, $note),
            ]));
            $voucher = ConBooks::write($business, 'con_bill', $project, $data['day'], $lines, $userId, $note, ['con_bill_id' => (string) $row->getKey()]);
            $row->forceFill(['state' => ConBill::CERTIFIED, 'sent_on' => $row->sent_on ?? $row->billed_on, 'certified_on' => $data['day'], 'certified_paisa' => $gross, 'retention_paisa' => $retention, 'advance_paisa' => $data['advance'], 'other_paisa' => $data['other'],
                'other_words' => $words === '' ? null : $words, 'voucher_id' => $voucher->getKey()])->save();
            self::audit($project, $row, 'certified');

            return $row->setRelation('voucher', $voucher);
        });
    }

    /** The voucher of a bill was taken back: it waits for the client again. Called by BillKeeper only. */
    public static function uncertify(ConBill $bill): void
    {
        $bill->forceFill(['state' => ConBill::SENT, 'certified_on' => null, 'certified_paisa' => null, 'retention_paisa' => 0, 'advance_paisa' => 0, 'other_paisa' => 0, 'other_words' => null, 'voucher_id' => null])->save();
    }

    // ------------------------------------------------------------------ parts

    /** @param Closure(ConBill, ConProject, Business): ConBill $do */
    private static function under(ConBill $bill, Closure $do): ConBill
    {
        return DB::transaction(function () use ($bill, $do) {
            $project = Projects::lock($bill->project);
            $row = ConBill::query()->withoutGlobalScope('business')->whereKey($bill->getKey())->lockForUpdate()->firstOrFail()->setRelation('project', $project);

            return $do($row, $project, Business::query()->findOrFail($project->business_id));
        });
    }

    /** @param array<string, mixed> $data */
    private static function fill(ConProject $project, ConBill $bill, array $data): void
    {
        [$from, $to] = [$data['from_day'] ?? null, $data['to_day'] ?? null];

        if ($from !== null && $to !== null && $to < $from) {
            throw new BillException('period', [], 'to_day');
        }

        $others = ConBill::query()->withoutGlobalScope('business')->where('project_id', $project->getKey())->where('state', '!=', ConBill::CANCELLED)->whereKeyNot($bill->getKey() ?? (string) Str::uuid())->orderBy('no')->get();

        if (! empty($data['is_final']) && $others->contains(fn (ConBill $b) => $b->no > $bill->no)) {
            throw new BillException('final_not_last', [], 'is_final');
        }

        $worths = self::walk($others->filter(fn (ConBill $b) => $b->no < $bill->no));
        $before = $worths === [] ? 0 : end($worths)['upto'];
        $lines = $data['lines'] ?? [];
        $sum = (int) array_sum(array_column($lines, 'amount'));
        [$upto, $own] = [$data['upto'] ?? null, $data['this'] ?? null];
        $work = $upto === null && $own === null && $lines !== [] ? $sum : self::thisOf($before, $upto, $own);

        if ($lines !== [] && $sum !== $work) {
            throw new BillException('lines_differ', ['lines' => Money::show($sum), 'bill' => Money::show($work)], 'lines');
        }

        $work > 0 || throw new BillException('sum', [], 'this');
        self::within($project, $before + $work, (bool) ($data['over_ok'] ?? false));

        $bill->forceFill([
            'is_final' => (bool) ($data['is_final'] ?? false), 'billed_on' => $data['billed_on'], 'from_day' => $from, 'to_day' => $to, 'basis' => $upto === null ? 'this' : 'upto', 'claim_paisa' => $upto ?? $work,
            'client_ref' => $data['client_ref'] ?? null, 'note' => $data['note'] ?? null,
        ]);

        // A later draft may have been typed as "all work so far": it must still be more than what is before it.
        foreach (self::walk($others->push($bill)->sortBy('no')->values()) as $worth) {
            $worth['this'] > 0 || throw new BillException('later_below', [], $upto === null ? 'this' : 'upto');
        }

        $bill->save();
        $bill->lines()->delete();

        foreach (array_values($lines) as $i => $line) {
            (new ConBillLine)->forceFill(['business_id' => $bill->business_id, 'bill_id' => $bill->getKey(), 'no' => $i + 1, 'what' => $line['what'], 'quantity' => $line['quantity'], 'unit' => $line['unit'] ?? null, 'rate_paisa' => $line['rate'], 'amount_paisa' => $line['amount']])->save();
        }

        $bill->unsetRelation('lines');
    }

    /** The work of this bill, from whichever was typed. @throws BillException sum, below_before, differ */
    private static function thisOf(int $before, ?int $upto, ?int $own): int
    {
        if ($upto === null && $own === null) {
            throw new BillException('sum', [], 'this');
        }

        if ($upto !== null && $upto <= $before) {
            throw new BillException('below_before', ['amount' => Money::show($before)], 'upto');
        }

        if ($upto !== null && $own !== null && $upto - $before !== $own) {
            throw new BillException('differ', ['this' => Money::show($upto - $before)], 'this');
        }

        $work = $own ?? $upto - $before;

        return $work > 0 ? $work : throw new BillException('sum', [], 'this');
    }

    /** More than the contract needs a yes. */
    private static function within(ConProject $project, int $upto, bool $yes): void
    {
        if (! $yes && (int) $project->contract_paisa > 0 && $upto > $project->contract_paisa) {
            throw new BillException('over_contract', ['upto' => Money::show($upto), 'contract' => Money::show((int) $project->contract_paisa)], 'over_ok');
        }
    }

    private static function open(ConProject $project): void
    {
        $project->isOpen() || throw new BillException('closed', ['state' => $project->stateLabel()]);
    }

    private static function editable(ConBill $bill): void
    {
        $bill->isEditable() || throw new BillException('state', ['state' => $bill->stateLabel()]);
    }

    private static function last(ConProject $project): ?ConBill
    {
        return ConBill::query()->withoutGlobalScope('business')->where('project_id', $project->getKey())->where('state', '!=', ConBill::CANCELLED)->orderByDesc('no')->first();
    }

    private static function audit(ConProject $project, ConBill $bill, string $event, ?string $reason = null): void
    {
        Audit::record('service.contractor.bill.'.$event, $bill->setRelation('project', $project),
            summary: __('con_bills.audit.bill_'.$event, ['project' => $project->name, 'bill' => $bill->label('bn'), 'amount' => Money::show($bill->certified_paisa ?? $bill->claim_paisa)], 'bn').($reason === null ? '' : ': '.$reason), business: Business::query()->find($project->business_id));
    }
}
