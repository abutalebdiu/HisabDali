<?php

namespace App\Modules\Family\Support;

use App\Models\Business;
use App\Modules\Home\Support\HomeWords;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M53.02 Reading the costs of a family: common ones and those of each member,
 * always from the ledger and always through FamilyRights, so a sum on a page
 * is made only of what its reader may see. For who sees everything, common
 * and own of all together are all costs of the books.
 *
 * Whoever sees the common costs only gets, of the entries nobody marked,
 * those written as a cost: tax kept back from savings, money lent that does
 * not come back and the like tell of somebody's savings and loans, and stay
 * with who may open those.
 *
 * Added by hand (batch 32).
 */
final class FamilyBook
{
    /**
     * Costs of a time, newest first; what was undone within it is left out. $only: a member, 'common', or null = all the reader may see.
     *
     * @return list<array{id: ?string, day: CarbonImmutable, number: ?string, type: ?string, plain: bool, heads: string, words: ?string, paisa: int, member_id: ?string, marked: bool, paid_by: ?string, created_by: ?string}>
     */
    public static function costs(Business $business, FamilyRights $rights, string $from, string $until, ?string $only = null): array
    {
        $name = app()->getLocale() === 'en' ? 'a.name_en' : 'a.name_bn';
        $rows = self::base($business, $rights, $from, $until)
            ->when($only !== null, fn (Builder $q) => $only === FamilyCosts::COMMON ? $q->whereNull('m.member_id') : $q->where('m.member_id', $only))
            ->groupBy('v.id', 'v.number', 'v.voucher_type', 'v.voucher_date', 'v.notes', 'v.created_by', 'v.status', 'm.voucher_id', 'm.member_id', 'm.paid_by')->groupByRaw('CASE WHEN v.id IS NULL THEN e.id END')
            ->selectRaw("v.id, v.number, v.voucher_type, v.voucher_date, v.notes, v.created_by, v.status, m.voucher_id as marked, m.member_id, m.paid_by, min(l.entry_date) as day, max(e.posted_at) as at, sum(l.debit - l.credit) as paisa, string_agg(distinct {$name}, ', ') as heads")
            ->orderByDesc('day')->orderByDesc('at')->get();

        return $rows->filter(fn ($r) => (int) $r->paisa !== 0)->map(fn ($r) => [
            'id' => $r->id === null ? null : (string) $r->id, 'day' => CarbonImmutable::parse($r->day), 'number' => $r->number, 'type' => $r->voucher_type, 'plain' => in_array($r->voucher_type, Family::TYPES, true) && $r->status === 'posted',
            'heads' => (string) $r->heads, 'words' => HomeWords::show($r->notes), 'paisa' => (int) $r->paisa, 'member_id' => $r->member_id, 'marked' => $r->marked !== null,
            // Who paid is told to who sees everything, and to the payer.
            'paid_by' => $rights->seesAll() || $r->paid_by === $rights->memberId() ? $r->paid_by : null, 'created_by' => $r->created_by,
        ])->values()->all();
    }

    /** Sums by whose cost it is: 'common' first, then each member the reader may see. @return array<string, int> */
    public static function byMember(Business $business, FamilyRights $rights, string $from, string $until): array
    {
        $rows = self::base($business, $rights, $from, $until)->groupBy('m.member_id')->selectRaw('m.member_id, sum(l.debit - l.credit) as paisa')->get();
        $out = $rights->seesShared() ? [FamilyCosts::COMMON => 0] : [];

        foreach ($rows as $row) {
            $out[$row->member_id === null ? FamilyCosts::COMMON : (string) $row->member_id] = (int) $row->paisa;
        }

        return $out;
    }

    /** Sums by heading, largest first. @return list<array{name: string, paisa: int}> */
    public static function byHeading(Business $business, FamilyRights $rights, string $from, string $until, ?string $only = null): array
    {
        $name = app()->getLocale() === 'en' ? 'a.name_en' : 'a.name_bn';

        return self::base($business, $rights, $from, $until)
            ->when($only !== null, fn (Builder $q) => $only === FamilyCosts::COMMON ? $q->whereNull('m.member_id') : $q->where('m.member_id', $only))
            ->groupBy('a.id')->selectRaw("a.id, {$name} as name, sum(l.debit - l.credit) as paisa")->orderByDesc('paisa')->get()
            ->filter(fn ($r) => (int) $r->paisa !== 0)->map(fn ($r) => ['name' => (string) $r->name, 'paisa' => (int) $r->paisa])->values()->all();
    }

    /** Sums by heading, by whose cost it is and by month, for the budget of a year and the summary of a month (batch 33). @return list<array{account_id: string, member_id: ?string, month: string, paisa: int}> */
    public static function table(Business $business, FamilyRights $rights, string $from, string $until): array
    {
        return self::base($business, $rights, $from, $until)->groupBy('a.id', 'm.member_id')->groupByRaw("to_char(l.entry_date, 'YYYY-MM')")
            ->selectRaw("a.id as account_id, m.member_id, to_char(l.entry_date, 'YYYY-MM') as month, sum(l.debit - l.credit) as paisa")->get()->filter(fn ($r) => (int) $r->paisa !== 0)
            ->map(fn ($r) => ['account_id' => (string) $r->account_id, 'member_id' => $r->member_id === null ? null : (string) $r->member_id, 'month' => (string) $r->month, 'paisa' => (int) $r->paisa])->values()->all();
    }

    /** What each member put in: into the purse, or paid from the own pocket. Only the own for who does not see everything; '' = nobody was named. @return array<string, int> */
    public static function given(Business $business, FamilyRights $rights, string $from, string $until): array
    {
        return self::givenBase($business, $rights, $from, $until)->groupBy('m.paid_by')->selectRaw("coalesce(m.paid_by::text, '') as who, sum(l.credit - l.debit) as paisa")->pluck('paisa', 'who')
            ->map(fn ($p) => (int) $p)->filter(fn (int $p) => $p !== 0)->all();
    }

    /** Money put into the purse, one by one (what was paid from the own pocket stands with the costs). @return list<array{id: string, day: CarbonImmutable, words: ?string, paisa: int, paid_by: ?string, created_by: ?string}> */
    public static function gifts(Business $business, FamilyRights $rights, string $from, string $until): array
    {
        return self::givenBase($business, $rights, $from, $until)->where('v.voucher_type', 'family_give')
            ->groupBy('v.id', 'v.notes', 'v.created_by', 'm.paid_by')->selectRaw('v.id, v.notes, v.created_by, m.paid_by, min(l.entry_date) as day, max(e.posted_at) as at, sum(l.credit - l.debit) as paisa')->orderByDesc('day')->orderByDesc('at')->get()
            ->filter(fn ($r) => (int) $r->paisa !== 0)->map(fn ($r) => ['id' => (string) $r->id, 'day' => CarbonImmutable::parse($r->day), 'words' => HomeWords::show($r->notes), 'paisa' => (int) $r->paisa, 'paid_by' => $r->paid_by, 'created_by' => $r->created_by])->values()->all();
    }

    /**
     * Only information, never a debt: the common costs divided by the parts the head set, and beside them what each one
     * put in. own = the own costs, which the money of the family or the own pocket paid. more = what was given above the
     * part and the own costs (less when below zero).
     *
     * @return list<array{member_id: string, name: string, parts: int, part: int, own: int, given: int, more: int}>
     */
    public static function shares(Business $business, FamilyRights $rights, string $from, string $until): array
    {
        if (! Family::shares($business) || ! $rights->seesShared()) {
            return [];
        }

        // Everybody gets the same part: of the common costs that every such reader can see.
        $sums = [FamilyCosts::COMMON => self::byMember($business, new FamilyRights(FamilyRights::SHARED_OWN, false, null), $from, $until)[FamilyCosts::COMMON] ?? 0] + self::byMember($business, $rights, $from, $until);
        $given = self::given($business, $rights, $from, $until);
        $members = Members::query($business)->where(fn ($q) => $q->where('parts', '>', 0))->whereNull('stopped_at')->orderByDesc('is_head')->orderBy('created_at')->get(['id', 'name', 'parts']);
        $parts = self::divide((int) ($sums[FamilyCosts::COMMON] ?? 0), $members->pluck('parts', 'id')->map(fn ($p) => (int) $p)->all());

        return $members->filter(fn ($m) => $rights->seesAll() || (string) $m->getKey() === $rights->memberId())->map(function ($m) use ($sums, $given, $parts) {
            $id = (string) $m->getKey();
            [$part, $own, $gave] = [$parts[$id] ?? 0, (int) ($sums[$id] ?? 0), (int) ($given[$id] ?? 0)];

            return ['member_id' => $id, 'name' => (string) $m->name, 'parts' => (int) $m->parts, 'part' => $part, 'own' => $own, 'given' => $gave, 'more' => $gave - $part - $own];
        })->values()->all();
    }

    /** Ids of the vouchers of this family that hold a cost, for marking. */
    public static function costVouchers(Business $business): Builder
    {
        return DB::table('ledger_entries as fe')->join('ledger_lines as fl', 'fl.entry_id', '=', 'fe.id')->join('accounts as fa', 'fa.id', '=', 'fl.account_id')
            ->where('fe.business_id', $business->getKey())->whereNotNull('fe.voucher_id')->where('fa.account_type', 'expense')->select('fe.voucher_id');
    }

    /** @param array<string, int> $parts @return array<string, int> paisa by member; together exactly the sum */
    public static function divide(int $paisa, array $parts): array
    {
        $all = array_sum($parts);

        if ($all === 0) {
            return [];
        }

        $out = array_map(fn (int $p) => intdiv($paisa * $p, $all), $parts);
        $left = $paisa - array_sum($out);

        // The paisa that cannot be divided go to the first ones.
        foreach (array_keys($out) as $id) {
            if ($left === 0) {
                break;
            }
            $out[$id] += $left <=> 0;
            $left -= $left <=> 0;
        }

        return $out;
    }

    /** Lines of the headings of costs, only those the reader may see. */
    private static function base(Business $business, FamilyRights $rights, string $from, string $until): Builder
    {
        $me = $rights->memberId();
        $lines = self::lines($business, $from, $until)->where('a.account_type', 'expense')->where('l.is_closing', false);

        return match ($rights->sees) {
            FamilyRights::ALL => $lines,
            FamilyRights::SHARED_OWN => $lines->where(fn (Builder $q) => $q
                ->where(fn (Builder $c) => $c->whereNull('m.member_id')->where(fn (Builder $k) => $k->whereNotNull('m.voucher_id')->orWhereIn('v.voucher_type', ['expense', 'family_cost'])))
                ->when($me !== null, fn (Builder $o) => $o->orWhere('m.member_id', $me))),
            FamilyRights::OWN => $me === null ? $lines->whereRaw('1 = 0') : $lines->where('m.member_id', $me),
            default => $lines->whereRaw('1 = 0'),
        };
    }

    private static function givenBase(Business $business, FamilyRights $rights, string $from, string $until): Builder
    {
        $lines = self::lines($business, $from, $until)->where('a.code', FamilyCosts::GIVEN)->where('l.is_closing', false);

        return $rights->seesAll() ? $lines : ($rights->memberId() === null || $rights->sees === FamilyRights::NONE ? $lines->whereRaw('1 = 0') : $lines->where('m.paid_by', $rights->memberId()));
    }

    private static function lines(Business $business, string $from, string $until): Builder
    {
        return DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->leftJoin('family_marks as m', 'm.voucher_id', '=', 'v.id')
            ->where('l.business_id', $business->getKey())->whereBetween('l.entry_date', [$from, $until]);
    }
}
