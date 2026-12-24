<?php

namespace App\Modules\MosqueCosts\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\Funds\Support\Funds;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\IncomeExpense\Support\IncomeExpenseSettings;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M48.04 The costs of a mosque: the short form behind the big buttons
 * (electricity, water, repair ...), which writes an ordinary expense voucher
 * (EX) through CategoryVouchers, and a month by heading and fund beside the
 * month before, from the ledger. A cost written here can be taken back here.
 * Added by hand (batch 30).
 */
final class Costs
{
    /** Button => the headings it writes on; the first one the business has. "other" asks for the heading. */
    public const KINDS = [
        'electricity' => ['5110', '5290'], 'water' => ['5110', '5290'], 'repair' => ['5160', '5290'], 'cleaning' => ['5290'], 'gathering' => ['5984'], 'help' => ['5978'], 'building' => ['5979'], 'other' => [],
    ];

    /** Headings of the expense form that a mosque gets when it first writes such a cost. */
    private const SYSTEM = ['5978', '5979', '5984'];

    /**
     * @param  array<string, mixed>  $data  kind, paisa, day, account_id (cash, bank ...), fund_id, words, people, party_id, project_id, heading_id (kind other), form_key
     *
     * @throws CommunityException|VoucherException project, heading, party
     */
    public static function record(Business $business, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $kind = (string) $data['kind'];
            $project = filled($data['project_id'] ?? null) ? (string) $data['project_id'] : null;

            if ($project !== null && ! Projects::takes($business, $project)) {
                throw new CommunityException('project', [], 'project_id', 'mosque_costs');
            }

            $party = filled($data['party_id'] ?? null) ? (string) $data['party_id'] : null;

            if ($party !== null && ! array_key_exists($party, self::suppliers($business))) {
                throw new CommunityException('party', [], 'party_id', 'mosque_costs');
            }

            $words = trim((string) ($data['words'] ?? ''));

            if ($kind === 'help' && (int) ($data['people'] ?? 0) > 0) {
                $words = trim(__('mosque_costs.people_words', ['n' => Display::number((int) $data['people'])], 'bn').($words === '' ? '' : ', '.$words));
            }

            return CategoryVouchers::record($business, 'expense', [
                'voucher_date' => $data['day'], 'party_id' => $party, 'operation_id' => $project, 'notes' => mb_substr($words, 0, 500), 'client_uuid' => $data['form_key'] ?? null, 'mosque_cost' => $kind,
                'lines' => [['account_id' => self::heading($business, $kind, $data['heading_id'] ?? null), 'amount_paisa' => (int) $data['paisa'], 'description' => $kind === 'other' ? null : (string) __('mosque_costs.kinds.'.$kind, [], 'bn')]],
                'payments' => [['account_id' => (string) $data['account_id'], 'amount_paisa' => (int) $data['paisa']]],
            ] + (array_key_exists('fund_id', $data) ? ['fund_id' => $data['fund_id'] ?: null] : []), $userId);
        });
    }

    /** Only what was written on this page. @throws VoucherException */
    public static function undo(Voucher $voucher, string $why, string $userId): Voucher
    {
        abort_unless(self::isOwn($voucher), 404);
        VoucherAccess::assertMayTakeBack();

        return Vouchers::reverse($voucher, $why, $userId);
    }

    public static function isOwn(Voucher $voucher): bool
    {
        return $voucher->voucher_type === 'expense' && $voucher->metaValue('mosque_cost') !== null;
    }

    /** Headings for "other": those of the expense form. @return array<string, string> */
    public static function headings(): array
    {
        return CategoryVouchers::categoryOptions('expense');
    }

    /** People and shops to choose from; nobody of the private lists (members, donors). @return array<string, string> */
    public static function suppliers(Business $business): array
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', 'active')->whereHas('roles', fn ($r) => $r->where('role_key', 'supplier')->whereNull('archived_at'))->orderBy('name')->limit(500)->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    /** Every cost of the business between two days, the newest first; the vouchers of the expense form and of this page. */
    public static function list(Business $business, string $from, string $until): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'expense')->whereBetween('voucher_date', [$from, $until])->with(['lines.account', 'operation'])->orderByDesc('voucher_date')->orderByDesc('created_at');
    }

    /**
     * A month beside the one before, from the books (a bill not paid yet too).
     *
     * @param  string  $month  "2026-12"
     * @return array{heads: list<array{name: string, now: int, before: int}>, funds: list<array{name: string, now: int, before: int}>, now: int, before: int}
     */
    public static function month(Business $business, string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01');
        $before = $first->subMonth();
        $rows = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('a.account_type', 'expense')->where('l.is_closing', false)
            ->whereBetween('l.entry_date', [$before->toDateString(), $first->endOfMonth()->toDateString()])
            ->groupBy('a.id', 'a.name_bn', 'a.name_en', 'l.fund_id')->selectRaw('a.id, a.name_bn, a.name_en, l.fund_id, sum(case when l.entry_date >= ? then l.debit - l.credit else 0 end) as now, sum(case when l.entry_date < ? then l.debit - l.credit else 0 end) as before', [$first->toDateString(), $first->toDateString()])->get();
        $names = Funds::names($business);
        $sum = fn ($group, string $name) => ['name' => $name, 'now' => (int) $group->sum('now'), 'before' => (int) $group->sum('before')];
        $tidy = fn ($list) => $list->filter(fn (array $r) => $r['now'] !== 0 || $r['before'] !== 0)->sortByDesc('now')->values()->all();

        return [
            'heads' => $tidy($rows->groupBy('id')->map(fn ($g) => $sum($g, (string) (app()->getLocale() === 'en' ? $g->first()->name_en : $g->first()->name_bn)))),
            'funds' => $tidy($rows->groupBy(fn ($r) => (string) $r->fund_id)->map(fn ($g, $id) => $sum($g, $names[$id] ?? ''))),
            'now' => (int) $rows->sum('now'), 'before' => (int) $rows->sum('before'),
        ];
    }

    /** @throws CommunityException heading */
    private static function heading(Business $business, string $kind, ?string $asked): string
    {
        if ($kind === 'other') {
            return array_key_exists((string) $asked, self::headings()) ? (string) $asked : throw new CommunityException('heading', [], 'heading_id', 'mosque_costs');
        }

        return self::firstOf($business, self::KINDS[$kind], self::SYSTEM) ?? throw new CommunityException('heading', [], 'heading_id', 'mosque_costs');
    }

    /** The first of these headings that costs may be written on; the codes in $system are made when they are not there. @param list<string> $codes @param list<string> $system */
    public static function firstOf(Business $business, array $codes, array $system): ?string
    {
        foreach ($codes as $code) {
            $account = in_array($code, $system, true) ? SystemAccounts::ensure($business, $code) : Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', $code)->first();

            if ($account !== null && $account->isActive() && $account->is_category && ! in_array($account->code, IncomeExpenseSettings::codes('not_offered.expense'), true)) {
                return (string) $account->getKey();
            }
        }

        return null;
    }
}
