<?php

namespace App\Modules\SchoolCosts\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\EventCosts\Support\Costs as SupplierLists;
use App\Modules\EventCosts\Support\EventCostException;
use App\Modules\Funds\Support\Funds;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\MosqueCosts\Support\Costs as Headings;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M73.05 The costs of a school or madrasa: the short form behind the big
 * buttons (boarding and food, exams and books, power ...). Each is one
 * ordinary expense (EX) through CategoryVouchers, out of the general money or
 * a fund, paid at once or owed to a shop; vouchers.meta "school_cost" says
 * which button it was. Every sum is read from the ledger, so what is taken
 * back on another page is out of it here too. A fund never pays more than it
 * holds (Funds). The pay of teachers stands in MosquePay and is on no list
 * here. Added by hand (batch 43).
 */
final class Costs
{
    /** Button => the headings it writes on; the first one the business has. "other" asks for the heading. */
    public const KINDS = ['food' => ['5946'], 'lesson' => ['5947'], 'power' => ['5110', '5290'], 'rent' => ['5100', '5290'], 'repair' => ['5160', '5290'], 'office' => ['5130', '5290'], 'event' => ['5984'], 'other' => []];

    /** Headings of the expense form that a school gets when it first writes a cost. */
    public const SYSTEM = ['5946', '5947', '5984'];

    /**
     * One cost. A form sent twice (form_key) writes it once.
     *
     * @param  array<string, mixed>  $data  kind, paisa, day, pay (now or owed), account_id (now), party_id or who (a shop; needed when owed), fund_id (null = the general one), heading_id (kind other), words, form_key
     *
     * @throws CommunityException|VoucherException heading, account, supplier, who, fund_short
     */
    public static function write(Business $business, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $kind = isset(self::KINDS[$data['kind'] ?? '']) ? (string) $data['kind'] : 'other';
            $now = $data['pay'] === 'now';
            ! $now || array_key_exists((string) ($data['account_id'] ?? ''), MoneyAccounts::options()) || throw self::no('account', 'account_id');

            try {
                $party = SupplierLists::supplier($business, $data);
            } catch (EventCostException) {
                throw self::no('supplier', 'party_id');
            }

            $now || $party !== null || throw self::no('who', 'who');

            return CategoryVouchers::record($business, 'expense', [
                'voucher_date' => $data['day'], 'party_id' => $party?->getKey(), 'notes' => Str::squish((string) ($data['words'] ?? '')), 'school_cost' => ['kind' => $kind], 'client_uuid' => strtolower((string) $data['form_key']),
                'fund_id' => filled($data['fund_id'] ?? null) ? (string) $data['fund_id'] : null,
                'lines' => [['account_id' => self::heading($business, $kind, $data['heading_id'] ?? null), 'amount_paisa' => (int) $data['paisa'], 'description' => $kind === 'other' ? null : (string) __('school_costs.kinds.'.$kind, [], 'bn')]],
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
        return $voucher->voucher_type === 'expense' && $voucher->metaValue('school_cost') !== null;
    }

    /** The own entry of today, or whoever may take back entries at all. */
    public static function mayUndo(Voucher $voucher, ?string $userId): bool
    {
        if (! $voucher->isPosted() || ! self::isOwn($voucher) || ! Access::allows('education.school.cost.record') || (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner())) {
            return false;
        }

        return Access::allows('core.ledger.voucher.reverse') || ((string) $voucher->created_by === $userId && $voucher->created_at?->copy()->timezone('Asia/Dhaka')->toDateString() === CommunitySettings::today());
    }

    /** Headings for "other": those of the expense form without the pay. @return array<string, string> */
    public static function headings(Business $business): array
    {
        $pay = DB::table('accounts')->where('business_id', $business->getKey())->whereIn('code', CostFigures::PAY)->pluck('id')->map(strval(...))->all();

        return array_diff_key(CategoryVouchers::categoryOptions('expense'), array_flip($pay));
    }

    /** Every cost between two days, the newest first: of this page and of the expense form, without pay. */
    public static function list(Business $business, string $from, string $until): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'expense')->whereBetween('voucher_date', [$from, $until])
            ->whereDoesntHave('lines', fn ($q) => $q->withoutGlobalScope('business')->whereHas('account', fn ($a) => $a->withoutGlobalScope('business')->whereIn('code', CostFigures::PAY)))
            ->with(['lines.account', 'party'])->orderByDesc('voucher_date')->orderByDesc('created_at')->orderBy('id');
    }

    /**
     * A month beside the one before, by heading and by fund, from the books (a bill not paid yet too), without pay.
     *
     * @param  string  $month  "2026-12"
     * @return array{heads: list<array{name: string, now: int, before: int}>, funds: list<array{name: string, now: int, before: int}>, now: int, before: int}
     */
    public static function month(Business $business, string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01');
        $day = $first->toDateString();
        $rows = CostFigures::lines($business, $first->subMonth()->toDateString(), $first->endOfMonth()->toDateString())->whereNotIn('a.code', CostFigures::PAY)
            ->groupBy('a.id', 'a.name_bn', 'a.name_en', 'l.fund_id')->selectRaw('a.id, a.name_bn, a.name_en, l.fund_id, sum(case when l.entry_date >= ? then l.debit - l.credit else 0 end) as now, sum(case when l.entry_date < ? then l.debit - l.credit else 0 end) as before', [$day, $day])->get();
        $names = Funds::names($business);
        $sum = fn ($group, string $name) => ['name' => $name, 'now' => (int) $group->sum('now'), 'before' => (int) $group->sum('before')];
        $tidy = fn ($list) => $list->filter(fn (array $r) => $r['now'] !== 0 || $r['before'] !== 0)->sortByDesc('now')->values()->all();

        return [
            'heads' => $tidy($rows->groupBy('id')->map(fn ($g) => $sum($g, (string) (app()->getLocale() === 'en' ? $g->first()->name_en : $g->first()->name_bn)))),
            'funds' => $tidy($rows->groupBy(fn ($r) => (string) $r->fund_id)->map(fn ($g, $id) => $sum($g, $names[$id] ?? ''))),
            'now' => (int) $rows->sum('now'), 'before' => (int) $rows->sum('before'),
        ];
    }

    public static function no(string $reason, string $field = 'form'): CommunityException
    {
        return new CommunityException($reason, [], $field, 'school_costs');
    }

    /** @throws CommunityException heading */
    private static function heading(Business $business, string $kind, ?string $asked): string
    {
        if ($kind === 'other') {
            return array_key_exists((string) $asked, self::headings($business)) ? (string) $asked : throw self::no('heading', 'heading_id');
        }

        return Headings::firstOf($business, self::KINDS[$kind], self::SYSTEM) ?? throw self::no('heading', 'kind');
    }
}
