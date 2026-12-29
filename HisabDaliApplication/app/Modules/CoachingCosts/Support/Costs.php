<?php

namespace App\Modules\CoachingCosts\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EventCosts\Support\Costs as SupplierLists;
use App\Modules\EventCosts\Support\EventCostException;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\MosqueCosts\Support\Costs as Headings;
use App\Modules\SchoolCosts\Support\CostFigures;
use App\Modules\SchoolCosts\Support\Costs as SchoolCosts;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M74.05 Rent and the other costs of a coaching centre: the short form behind
 * the big buttons, the way of SchoolCosts. Each is one ordinary expense (EX)
 * through CategoryVouchers, for the whole centre or for one batch (its
 * operation), paid at once or owed; vouchers.meta "coaching_cost" says which
 * button it was. Every sum is read from the ledger, so what is taken back or
 * written on another page is right here too. The pay of teachers stands in
 * EduPay and is on no list here. Added by hand (batch 44).
 */
final class Costs
{
    /** Button => the headings it writes on; the first one the business has. "other" asks for the heading. */
    public const KINDS = ['rent' => ['5100', '5290'], 'power' => ['5110', '5290'], 'sheet' => ['5947'], 'promo' => ['5190', '5290'], 'repair' => ['5160', '5290'], 'office' => ['5130', '5290'], 'other' => []];

    /** Headings of the expense form that a centre gets when it first writes a cost. */
    public const SYSTEM = ['5947'];

    /** Which button a cost of another page belongs to; the rest is "other". */
    private const BY_CODE = ['5100' => 'rent', '5110' => 'power', '5150' => 'power', '5947' => 'sheet', '5190' => 'promo', '5160' => 'repair', '5130' => 'office'];

    /**
     * One cost. A form sent twice (form_key) writes it once.
     *
     * @param  array<string, mixed>  $data  kind, paisa, day, pay (now or owed), account_id (now), batch (id of EduBatch; null = the whole centre), party_id or who (needed when owed), heading_id (kind other), words, form_key
     *
     * @throws CommunityException|VoucherException heading, account, supplier, who, batch
     */
    public static function write(Business $business, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $kind = isset(self::KINDS[$data['kind'] ?? '']) ? (string) $data['kind'] : 'other';
            $now = $data['pay'] === 'now';
            ! $now || array_key_exists((string) ($data['account_id'] ?? ''), MoneyAccounts::options()) || throw self::no('account', 'account_id');
            $batch = filled($data['batch'] ?? null) ? self::batches($business)->get((string) $data['batch']) ?? throw self::no('batch', 'batch') : null;

            try {
                $party = SupplierLists::supplier($business, $data);
            } catch (EventCostException) {
                throw self::no('supplier', 'party_id');
            }

            $now || $party !== null || throw self::no('who', 'who');

            return CategoryVouchers::record($business, 'expense', [
                'voucher_date' => $data['day'], 'party_id' => $party?->getKey(), 'operation_id' => $batch === null ? null : (string) $batch->operation_id, 'notes' => Str::squish((string) ($data['words'] ?? '')),
                'coaching_cost' => ['kind' => $kind], 'client_uuid' => strtolower((string) $data['form_key']),
                'lines' => [['account_id' => self::heading($business, $kind, $data['heading_id'] ?? null), 'amount_paisa' => (int) $data['paisa'], 'description' => $kind === 'other' ? null : (string) __('coaching_costs.kinds.'.$kind, [], 'bn')]],
                'payments' => $now ? [['account_id' => (string) $data['account_id'], 'amount_paisa' => (int) $data['paisa']]] : [],
            ], $userId);
        });
    }

    /** Only what was written on this page. @throws CommunityException|VoucherException not_yours */
    public static function undo(Voucher $voucher, string $why, string $userId): void
    {
        abort_unless(self::isOwn($voucher), 404);
        VoucherAccess::assertMayTakeBack();
        self::mayUndo($voucher, $userId) || throw self::no('not_yours', 'why');
        Vouchers::reverse($voucher, $why, $userId);
    }

    public static function isOwn(Voucher $voucher): bool
    {
        return $voucher->voucher_type === 'expense' && $voucher->metaValue('coaching_cost') !== null;
    }

    /** The own entry of today, or whoever may take back entries at all. */
    public static function mayUndo(Voucher $voucher, ?string $userId): bool
    {
        if (! $voucher->isPosted() || ! self::isOwn($voucher) || ! Access::allows('education.coaching.cost.record') || (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner())) {
            return false;
        }

        return Access::allows('core.ledger.voucher.reverse') || ((string) $voucher->created_by === $userId && $voucher->created_at?->copy()->timezone('Asia/Dhaka')->toDateString() === CommunitySettings::today());
    }

    /** Batches a cost can be for: a bill may come after the last lesson, so finished ones too. @return Collection<string, EduBatch> by id */
    public static function batches(Business $business): Collection
    {
        return Batches::query($business)->where('state', '!=', EduBatch::CANCELLED)->get()->sortBy(fn (EduBatch $x) => [$x->isOpen() ? 0 : 1, mb_strtolower($x->name())])->keyBy(fn (EduBatch $x) => (string) $x->getKey());
    }

    /**
     * Every cost between two days, the newest first: of this page and of the expense form, without pay.
     *
     * @param  ?string  $operationId  only of this batch
     */
    public static function list(Business $business, string $from, string $until, ?string $kind = null, ?string $operationId = null): Builder
    {
        return SchoolCosts::list($business, $from, $until)->with('operation')
            ->when($kind !== null || $operationId !== null, fn (Builder $q) => $q->whereIn('vouchers.id', self::lines($business, $from, $until)->when($kind !== null, fn ($l) => $l->whereRaw(self::kindOf().' = ?', [$kind]))->when($operationId !== null, fn ($l) => $l->where('l.operation_id', $operationId))->select('e.voucher_id')));
    }

    /**
     * A month beside the one before, by button and by batch, from the books (a bill not paid yet too), without pay.
     *
     * @param  string  $month  "2026-12"
     * @return array{kinds: list<array{key: string, name: string, now: int, before: int}>, batches: list<array{key: string, name: string, now: int, before: int}>, now: int, before: int}
     */
    public static function month(Business $business, string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01');
        $day = $first->toDateString();
        $rows = self::lines($business, $first->subMonth()->toDateString(), $first->endOfMonth()->toDateString())->groupByRaw('1, 2')
            ->selectRaw(self::kindOf().' as kind, l.operation_id as op, sum(case when l.entry_date >= ? then l.debit - l.credit else 0 end) as now, sum(case when l.entry_date < ? then l.debit - l.credit else 0 end) as before', [$day, $day])->get();
        $names = Batches::query($business)->get()->mapWithKeys(fn (EduBatch $x) => [(string) $x->operation_id => $x->name()])->all();
        $rows->each(fn ($r) => $r->op = isset($names[(string) $r->op]) ? (string) $r->op : '');
        $sums = fn (string $by, \Closure $name) => $rows->groupBy($by)->map(fn ($g, $key) => ['key' => (string) $key, 'name' => $name((string) $key), 'now' => (int) $g->sum('now'), 'before' => (int) $g->sum('before')])->filter(fn (array $r) => $r['now'] !== 0 || $r['before'] !== 0);

        return [
            'kinds' => $sums('kind', fn (string $k) => (string) __('coaching_costs.kinds.'.$k))->sortByDesc('now')->values()->all(),
            // The whole centre first, then the batches by name.
            'batches' => $sums('op', fn (string $op) => $names[$op] ?? (string) __('coaching_costs.whole'))->sortBy(fn (array $r) => [$r['key'] === '' ? 0 : 1, mb_strtolower($r['name'])])->values()->all(),
            'now' => (int) $rows->sum('now'), 'before' => (int) $rows->sum('before'),
        ];
    }

    /** Lines of costs without pay; l = the line, a = the account, e = the entry, v = the voucher if any. */
    private static function lines(Business $business, string $from, string $until): \Illuminate\Database\Query\Builder
    {
        return CostFigures::lines($business, $from, $until)->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->whereNotIn('a.code', CostFigures::PAY);
    }

    /** SQL: the button of a line. */
    private static function kindOf(): string
    {
        $when = implode(' ', array_map(fn ($code, string $kind) => "when '{$code}' then '{$kind}'", array_keys(self::BY_CODE), self::BY_CODE));

        return "coalesce(v.meta->'coaching_cost'->>'kind', case a.code {$when} else 'other' end)";
    }

    public static function no(string $reason, string $field = 'form'): CommunityException
    {
        return new CommunityException($reason, [], $field, 'coaching_costs');
    }

    /** @throws CommunityException heading */
    private static function heading(Business $business, string $kind, ?string $asked): string
    {
        if ($kind === 'other') {
            return array_key_exists((string) $asked, SchoolCosts::headings($business)) ? (string) $asked : throw self::no('heading', 'heading_id');
        }

        return Headings::firstOf($business, self::KINDS[$kind], self::SYSTEM) ?? throw self::no('heading', 'kind');
    }
}
