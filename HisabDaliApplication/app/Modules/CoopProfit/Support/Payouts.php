<?php

namespace App\Modules\CoopProfit\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoopMembers\Support\CoopBooks;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopProfit\Models\ProfitPart;
use App\Modules\CoopProfit\Models\ProfitShare;
use App\Modules\CoopSavings\Support\Collect;
use App\Modules\CoopSavings\Support\Savings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * M49.05 Shared profit given to the members: into their savings (no money
 * moves) or in money, whole or in parts, never more than is still theirs;
 * and what the cooperative development fund gets. One voucher
 * (coop_profit_pay) for each member, all or nobody, once for a form. What is
 * still to give is always the ledger (2210 by party, 2220). Of more than one
 * year the oldest is given first. Added by hand (batch 31).
 */
final class Payouts
{
    public const TYPE = 'coop_profit_pay';

    /** The way that is no account. */
    public const SAVINGS = 'savings';

    /** What members have still to get. @param list<string>|null $partyIds @return array<string, int> party id => paisa, above 0 only */
    public static function open(Business|string $business, ?array $partyIds = null, ?string $until = null): array
    {
        return array_filter(CoopBooks::all($business, ProfitPlan::MEMBERS, $partyIds, $until), fn (int $n) => $n > 0);
    }

    public static function of(Party $party): int
    {
        return CoopBooks::of($party, ProfitPlan::MEMBERS);
    }

    /** What the development fund has still to get. */
    public static function fund(Business $business, ?string $until = null): int
    {
        return (int) CoopBooks::lines($business, [ProfitPlan::ACCOUNTS['dev']])->when($until !== null, fn ($q) => $q->where('l.entry_date', '<=', $until))->selectRaw('coalesce(sum(l.credit), 0) - coalesce(sum(l.debit), 0) as n')->value('n');
    }

    /**
     * @param  array<string, int>  $sums  party id => paisa
     * @param  array{to: string, day: string, key: string, note?: ?string}  $form  to: "savings" or an account
     * @return list<Voucher>
     *
     * @throws CoopException|VoucherException|PostingException nobody, more_than_open, not_yet, not_now_member, not_member
     */
    public static function pay(Business $business, array $sums, array $form, string $userId): array
    {
        return DB::transaction(function () use ($business, $sums, $form, $userId) {
            Members::lock($business);
            $sums = array_filter($sums, fn (int $n) => $n > 0);
            $sums === [] && throw ProfitPlan::no('nobody', [], 'pick');
            $people = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_keys($sums))->get()->keyBy(fn (Party $p) => (string) $p->getKey());
            $people->count() === count($sums) || throw ProfitPlan::no('not_member', [], 'pick');
            [$open, $then] = [self::open($business, array_keys($sums)), self::open($business, array_keys($sums), $form['day'])];
            $keys = collect($sums)->map(fn (int $n, string $id) => Uuid::uuid5($form['key'], $id)->toString());
            $done = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('client_uuid', $keys->values())->get()->keyBy('client_uuid');
            $made = [];

            foreach ($sums as $id => $paisa) {
                if ($done->has($keys[$id])) {
                    $made[] = $done[$keys[$id]];

                    continue;
                }

                $party = $people[$id];
                $paisa > ($open[$id] ?? 0) && throw ProfitPlan::no('more_than_open', ['name' => (string) $party->name, 'sum' => Money::show($open[$id] ?? 0)], 'pick');
                $paisa > ($then[$id] ?? 0) && throw ProfitPlan::no('not_yet', ['name' => (string) $party->name, 'date' => Display::date(CarbonImmutable::parse($form['day'])), 'sum' => Money::show($then[$id] ?? 0)], 'day');
                $form['to'] === self::SAVINGS && ! Members::isActive($party) && throw ProfitPlan::no('not_now_member', ['name' => (string) $party->name], 'to');
                $made[] = $voucher = self::voucher($business, $form['to'] === self::SAVINGS ? self::account($business, CoopBooks::SAVINGS) : $form['to'], ProfitPlan::MEMBERS, $paisa, $form, $keys[$id], $party, $userId);
                $form['to'] === self::SAVINGS && Collect::fromProfit($voucher, $party, $paisa, $form['day']);
            }

            count($made) > $done->count() && Audit::record('community.association.profit.paid', $business, summary: __('coop_profit.audit.paid', ['n' => Display::number(count($made))], 'bn'), meta: ['people' => count($made), 'day' => $form['day']], business: $business);

            return $made;
        });
    }

    /** Money to the cooperative development fund. @param array{to: string, day: string, key: string, note?: ?string} $form @throws CoopException|VoucherException|PostingException fund_more, fund_not_yet */
    public static function payFund(Business $business, int $paisa, array $form, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $paisa, $form, $userId) {
            Members::lock($business);
            $done = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', strtolower($form['key']))->first();

            if ($done !== null) {
                return $done;
            }

            $paisa > ($open = self::fund($business)) && throw ProfitPlan::no('fund_more', ['sum' => Money::show(max(0, $open))], 'sum');
            $paisa > ($then = self::fund($business, $form['day'])) && throw ProfitPlan::no('fund_not_yet', ['date' => Display::date(CarbonImmutable::parse($form['day'])), 'sum' => Money::show(max(0, $then))], 'day');

            return self::voucher($business, $form['to'], ProfitPlan::ACCOUNTS['dev'], $paisa, $form, $form['key'], null, $userId);
        });
    }

    /** Was anything of this year given already? The oldest is given first, so what is still open has to hold this year and those written after it. */
    public static function taken(ProfitShare $share): bool
    {
        $from = fn ($q) => $q->withoutGlobalScope('business')->where('business_id', $share->business_id)->where('state', ProfitShare::BOOKED)->where('booked_at', '>=', $share->booked_at);
        $needed = ProfitPart::query()->withoutGlobalScope('business')->whereHas('share', $from)->whereIn('party_id', $share->parts()->where('paisa', '>', 0)->select('party_id'))->groupBy('party_id')->selectRaw('party_id, sum(paisa) as n')->toBase()->pluck('n', 'party_id');
        $open = self::open((string) $share->business_id, $needed->keys()->map(strval(...))->all());

        return $needed->contains(fn ($n, $party) => ($open[(string) $party] ?? 0) < (int) $n)
            || ($share->dev_paisa > 0 && self::fund($share->business) < (int) $from(ProfitShare::query())->sum('dev_paisa'));
    }

    /** Everything given, newest first, what was taken back too. */
    public static function given(Business $business): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', self::TYPE)->with(['party', 'lines.account'])->orderByDesc('voucher_date')->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Did it go into the savings? The line with the money is the credit. */
    public static function target(Voucher $voucher): ?VoucherLine
    {
        return $voucher->loadMissing('lines.account')->lines->firstWhere('side', 'credit');
    }

    public static function toSavings(Voucher $voucher): bool
    {
        return self::target($voucher)?->account?->code === CoopBooks::SAVINGS;
    }

    /** Where it went, in words. */
    public static function way(Voucher $voucher, ?string $locale = null): string
    {
        $account = self::target($voucher)?->account;

        return self::toSavings($voucher) ? (string) __('coop_profit.pay.savings', [], $locale) : (string) (($locale ?? app()->getLocale()) === 'en' ? ($account?->name_en ?: $account?->name_bn) : $account?->name_bn);
    }

    /**
     * Members with something still to get, by number.
     *
     * @return Collection<int, object{party: Party, number: ?int, paisa: int, now: bool}>
     */
    public static function waiting(Business $business, string $words = ''): Collection
    {
        $open = self::open($business);
        $now = Members::query($business)->whereIn('parties.id', array_keys($open))->pluck('parties.id')->map(strval(...))->flip();
        $numbers = DB::table('community_people')->where('business_id', $business->getKey())->whereIn('party_id', array_keys($open))->pluck('number', 'party_id');
        $typed = Savings::numberOf($words);

        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_keys($open))->get()
            ->map(fn (Party $p) => (object) ['party' => $p, 'number' => isset($numbers[(string) $p->getKey()]) ? (int) $numbers[(string) $p->getKey()] : null, 'paisa' => $open[(string) $p->getKey()], 'now' => $now->has((string) $p->getKey())])
            ->filter(fn (object $r) => $words === '' || mb_stripos((string) $r->party->name, $words) !== false || ($typed !== null && $r->number === $typed))
            ->sortBy([fn (object $a, object $b) => ($a->number ?? PHP_INT_MAX) <=> ($b->number ?? PHP_INT_MAX), fn (object $a, object $b) => $a->party->name <=> $b->party->name])->values();
    }

    // ------------------------------------------------------------------ steps

    /** @param array{day: string, note?: ?string} $form */
    private static function voucher(Business $business, string $to, string $from, int $paisa, array $form, string $key, ?Party $party, string $userId): Voucher
    {
        return Vouchers::create($business, self::TYPE, ['voucher_date' => $form['day'], 'party_id' => $party === null ? null : (string) $party->getKey(), 'client_uuid' => $key, 'notes' => blank($form['note'] ?? null) ? null : $form['note'], 'meta' => ['kind' => $party === null ? 'fund' : 'member']], [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::account($business, $from), 'side' => 'debit', 'amount_paisa' => $paisa],
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $to, 'side' => 'credit', 'amount_paisa' => $paisa],
        ], $userId);
    }

    private static function account(Business $business, string $code): string
    {
        return (string) SystemAccounts::ensure($business, $code)->getKey();
    }
}
