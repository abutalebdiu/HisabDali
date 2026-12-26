<?php

namespace App\Modules\CompanyDues\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CompanyDues\Models\CompanyBonus;
use App\Modules\CompanyDues\Models\CompanyTerm;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseDues;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M60.03 The only writer of company_terms, and what a shop owes a company.
 * The sum owed is the balance of 2010 and nothing else. What of it is late
 * comes from the open purchases (PurchaseDues) with the days agreed; where
 * the two differ the ledger is right:
 *
 *  - more open on purchases than owed (goods of a paid purchase given back,
 *    money paid ahead): the difference is taken off the oldest first;
 *  - more owed than open on purchases (a due of before the books, a cost on
 *    due): the rest stands apart, without a last day.
 *
 * So the parts always add up to what is owed. Added by hand (batch 36).
 */
final class Companies
{
    /** For a form: party id => name. @return array<string, string> */
    public static function options(Business $b): array
    {
        return self::all($b)->mapWithKeys(fn (CompanyTerm $c) => [(string) $c->party_id => (string) $c->party->name])->all();
    }

    /** With party, by name. @return Collection<int, CompanyTerm> */
    public static function all(Business $b): Collection
    {
        return CompanyTerm::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with('party')->get()->sortBy(fn (CompanyTerm $c) => mb_strtolower((string) $c->party->name))->values();
    }

    public static function has(Business $b, string $partyId): bool
    {
        return CompanyTerm::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $partyId)->exists();
    }

    /** One by the party, or 404. */
    public static function find(Business $b, string $partyId): CompanyTerm
    {
        Str::isUuid($partyId) || abort(404);

        return CompanyTerm::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $partyId)->with('party')->first() ?? abort(404);
    }

    /** Suppliers owed something that are not on the list: id => name. @return array<string, string> */
    public static function others(Business $b): array
    {
        $owed = array_filter(Suppliers::owedAll($b), fn (int $p) => $p > 0);

        return $owed === [] ? [] : Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', array_keys($owed))
            ->whereNotIn('id', CompanyTerm::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->select('party_id'))->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * What is owed to each company now, in a few queries.
     *
     * owed = what stands on 2010 (0 when nothing), they_owe = the other way
     * round; late, next_on and next_sum by the days agreed; other = owed, but
     * on no purchase; open = purchases, the oldest first, with what is still
     * to pay of each.
     *
     * @param  Collection<int, CompanyTerm>  $companies
     * @return array<string, array{owed: int, they_owe: int, late: int, next_on: ?string, next_sum: int, other: int, open: list<array{voucher: Voucher, left: int, last_on: ?string, days: ?int}>}> by party
     */
    public static function accounts(Business $b, Collection $companies, ?string $today = null): array
    {
        $today ??= CompanySettings::today();
        $balances = Suppliers::owedAll($b);
        $purchases = $companies->isEmpty() ? collect() : PurchaseDues::openPurchasesOf((string) $b->getKey(), $companies->pluck('party_id')->all())->groupBy('party_id');
        $out = [];

        foreach ($companies as $company) {
            $party = (string) $company->party_id;
            $balance = (int) ($balances[$party] ?? 0);
            $owed = max(0, $balance);
            $list = $purchases->get($party, collect());
            $over = max(0, (int) $list->sum('open_due_paisa') - $owed);
            $row = ['owed' => $owed, 'they_owe' => max(0, -$balance), 'late' => 0, 'next_on' => null, 'next_sum' => 0, 'other' => max(0, $owed - (int) $list->sum('open_due_paisa')), 'open' => []];

            foreach ($list as $p) {
                $less = min($over, (int) $p->open_due_paisa);
                $over -= $less;
                $left = (int) $p->open_due_paisa - $less;

                if ($left === 0) {
                    continue;
                }

                $last = self::lastDay($company, $p);
                $row['open'][] = ['voucher' => $p, 'left' => $left, 'last_on' => $last, 'days' => $last === null ? null : (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($last), false)];

                if ($last !== null && $last < $today) {
                    $row['late'] += $left;
                } elseif ($last !== null && ($row['next_on'] === null || $last <= $row['next_on'])) {
                    $row['next_sum'] = ($last === $row['next_on'] ? $row['next_sum'] : 0) + $left;
                    $row['next_on'] = $last;
                }
            }

            $out[$party] = $row;
        }

        return $out;
    }

    /** The last day to pay a purchase, or null when no days were agreed. */
    public static function lastDay(CompanyTerm $company, Voucher $purchase): ?string
    {
        return $company->pays_in_days === null ? null : CarbonImmutable::parse($purchase->voucher_date->toDateString())->addDays($company->pays_in_days)->toDateString();
    }

    /**
     * Everything with the company in one order of days, the oldest first, and
     * what was left to pay after each: the lines of 2010, and a purchase or a
     * return that was paid at once and a commission got in money (no change). What was taken back is left
     * out, both the entry and its undoing. The last line is what is owed.
     *
     * @return list<array{day: string, type: string, what: string, said: string, voucher_id: ?string, number: ?string, link: bool, sum: int, change: int, left: int}>
     */
    public static function statement(Business $b, string $partyId): array
    {
        $lines = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')
            ->where('l.business_id', $b->getKey())->where('l.party_id', $partyId)->where('a.code', PurchaseSettings::account('payable'))
            ->whereNull('e.reverses_entry_id')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as r')->whereColumn('r.reverses_entry_id', 'e.id'))
            ->groupBy('l.entry_id', 'l.entry_date', 'e.voucher_id', 'e.posted_at')->selectRaw('l.entry_id, l.entry_date, e.voucher_id, e.posted_at, sum(l.credit) - sum(l.debit) as change')->get();
        $vouchers = Voucher::withoutGlobalScope('business')->where('business_id', $b->getKey())->where(fn ($q) => $q->whereIn('id', $lines->pluck('voucher_id')->filter()->unique())
            ->orWhere(fn ($w) => $w->where('party_id', $partyId)->where('status', Voucher::POSTED)->where(fn ($t) => $t->whereIn('voucher_type', ['purchase', 'purchase_return'])->orWhereIn('id', CompanyBonus::query()->withoutGlobalScope('business')->where('party_id', $partyId)->select('voucher_id')))))->get()->keyBy('id');
        $rows = $lines->map(fn ($l) => ['day' => substr((string) $l->entry_date, 0, 10), 'at' => (string) $l->posted_at, 'voucher_id' => $l->voucher_id, 'change' => (int) $l->change])->all();

        foreach ($vouchers->except($lines->pluck('voucher_id')->filter()->all()) as $v) {
            $rows[] = ['day' => $v->voucher_date->toDateString(), 'at' => (string) $v->created_at, 'voucher_id' => (string) $v->getKey(), 'change' => 0];
        }

        usort($rows, fn (array $x, array $y) => [$x['day'], $x['at']] <=> [$y['day'], $y['at']]);
        $said = self::said($vouchers);
        $left = 0;

        return array_map(function (array $row) use ($vouchers, $said, &$left) {
            $v = $vouchers->get($row['voucher_id']);
            $left += $row['change'];

            return [
                'day' => $row['day'], 'type' => (string) $v?->voucher_type, 'what' => $v === null ? (string) __('company_dues.other_entry') : Vouchers::label($v->voucher_type), 'said' => $said[$row['voucher_id']] ?? '', 'voucher_id' => $row['voucher_id'], 'number' => $v?->number,
                'link' => $v !== null && VoucherAccess::canView($v->voucher_type), 'sum' => (int) $v?->total_paisa, 'change' => $row['change'], 'left' => $left,
            ];
        }, $rows);
    }

    /**
     * $data: party_id or party_name, pays_in_days, credit_limit_paisa, officer, agreed, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws CompanyException party, already
     */
    public static function add(Business $b, array $data, ?string $userId): CompanyTerm
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $party = self::party($b, $data);

            if (self::has($b, (string) $party->getKey())) {
                throw new CompanyException('already', ['name' => $party->name], 'party_id');
            }

            $company = new CompanyTerm;
            $company->forceFill(['business_id' => $b->getKey(), 'party_id' => $party->getKey(), 'created_by' => $userId] + self::words($data))->save();
            $company->setRelation('party', $party);
            Suppliers::ensureRole($party);
            Audit::record('commerce.feed_shop.company.created', $company, summary: (string) __('company_dues.audit.created', ['name' => $party->name], 'bn'), meta: ['pays_in_days' => $company->pays_in_days], business: $b);

            return $company;
        });
    }

    /** @param array<string, mixed> $data */
    public static function change(CompanyTerm $company, array $data): void
    {
        $company->forceFill(self::words($data));
        $changed = array_keys($company->getDirty());
        $company->save();
        // Which of the terms changed, not the words themselves.
        $changed === [] || Audit::record('commerce.feed_shop.company.updated', $company, summary: (string) __('company_dues.audit.updated', ['name' => $company->party->name], 'bn'), meta: ['fields' => $changed], business: (string) $company->business_id);
    }

    /** Off the list with its terms; the company, the books, targets and commissions stay. */
    public static function remove(CompanyTerm $company): void
    {
        $company->delete();
        Audit::record('commerce.feed_shop.company.deleted', $company, summary: (string) __('company_dues.audit.deleted', ['name' => $company->party->name], 'bn'), business: (string) $company->business_id);
    }

    // ------------------------------------------------------------------ steps

    /** What was bought or given back in words, else the note. @param Collection<string, Voucher> $vouchers @return array<string, string> */
    private static function said(Collection $vouchers): array
    {
        $en = app()->getLocale() === 'en';
        $items = VoucherLine::withoutGlobalScope('business')->whereIn('voucher_id', $vouchers->keys())->where('line_kind', VoucherLine::ITEM)->leftJoin('units as u', 'u.id', '=', 'voucher_lines.unit_id')->orderBy('line_no')
            ->get(['voucher_lines.voucher_id', 'voucher_lines.description', 'voucher_lines.qty', 'u.name_bn', 'u.name_en'])->groupBy('voucher_id');

        return $vouchers->map(fn (Voucher $v) => isset($items[$v->getKey()]) ? $items[$v->getKey()]->map(fn ($l) => trim($l->description.' '.Display::quantity($l->qty).' '.($en ? $l->name_en : $l->name_bn)))->implode(', ') : (string) $v->notes)->all();
    }

    /** @param array<string, mixed> $data @throws CompanyException party */
    private static function party(Business $b, array $data): Party
    {
        $mine = Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            return $mine->find($data['party_id']) ?? throw new CompanyException('party', [], 'party_id');
        }

        $name = trim((string) ($data['party_name'] ?? ''));
        $name === '' && throw new CompanyException('party', [], 'party_id');

        return $mine->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first() ?? Suppliers::quickAdd($b, $name);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data): array
    {
        return [
            'pays_in_days' => filled($data['pays_in_days'] ?? null) ? (int) $data['pays_in_days'] : null, 'credit_limit_paisa' => ((int) ($data['credit_limit_paisa'] ?? 0)) ?: null,
            'officer' => ($data['officer'] ?? null) ?: null, 'agreed' => ($data['agreed'] ?? null) ?: null, 'note' => ($data['note'] ?? null) ?: null,
        ];
    }
}
