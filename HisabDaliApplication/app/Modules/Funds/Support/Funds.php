<?php

namespace App\Modules\Funds\Support;

use App\Models\Business;
use App\Models\JournalEntry;
use App\Models\Voucher;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Modules\Funds\Models\Fund;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * M48.05 The funds a mosque keeps apart, as a dimension of the ledger. null
 * is the general fund everywhere: it has no row.
 *
 * Every line of a voucher carries the fund of its header, so what a fund
 * holds is its lines on cash, bank and wallets, and what was moved between
 * funds (account 3050), up to a day: always read from the ledger, never kept.
 *
 * A voucher gets its fund in one of two ways: the caller names it in the
 * header (fund_id, null for the general one), or the form that is being sent
 * has the field fund_id (partial funds::partials.pick) and the voucher type
 * is one of config('hisabdali.funds.forms'). Money posted without a voucher
 * goes through posting(). Only a mosque (M48), a building (M50) or a club (M51) and a school or madrasa (M73, batch 43) has funds.
 *
 * Added by hand (batch 30).
 */
final class Funds
{
    /** Who keeps funds apart: a mosque (M48.05) and a building (reserve fund, M50.04, batch 31) and a club, NGO or trust (M51.04, batch 32), a school or madrasa (M73.05, batch 43). */
    public const MODULES = ['M48', 'M50', 'M51', 'M73'];

    /** Kinds of fund a module offers (batch 31): zakat and orphans are for a mosque, the reserve for a building, one purpose for a club (batch 32). */
    private const KINDS = ['M48' => [Fund::BUILDING, Fund::ZAKAT, Fund::ORPHAN], 'M50' => [Fund::RESERVE], 'M51' => [Fund::PURPOSE], 'M73' => [Fund::LILLAH, Fund::ORPHAN, Fund::ZAKAT, Fund::BUILDING]];

    /** module => where its own words stand in lang funds; those of a mosque are the usual ones. */
    private const WORDS = ['community.building' => 'for_building', 'community.club' => 'for_club', 'education.school' => 'for_school'];

    /** A school says "তহবিল" where the others say "ফান্ড": one word of every sentence, in Bangla. */
    private const SCHOOL_WORD = ['ফান্ড' => 'তহবিল'];

    /** How the row of a fund is locked. */
    public const LOCK = 'for no key update';

    /** @var array<string, string>|null fund id => business id, of money taken back while a voucher is corrected; null = nothing is being corrected */
    private static ?array $later = null;

    public static function on(Business $business): bool
    {
        return array_intersect(self::MODULES, $business->enabledModules()) !== [];
    }

    /** Kinds that a new fund of this business may have. @return list<string> */
    public static function kinds(Business $business): array
    {
        return [...array_merge([], ...array_values(array_intersect_key(self::KINDS, array_flip($business->enabledModules())))), Fund::OTHER];
    }

    /** Where the permissions of its funds begin: those of the mosque, of the building, of the club or of the school, the first one that is on. */
    public static function area(Business $business): string
    {
        return (CommunityAccess::MODULES + CommunityAccess::NAMED)[array_values(array_intersect(self::MODULES, $business->enabledModules()))[0] ?? 'M48'];
    }

    /** May the reader see who gave money of a fund? Only a club keeps givers beside its funds; there it takes the right to see donors and what they gave (batch 32). */
    public static function seesGivers(Business $business): bool
    {
        return in_array('M51', $business->enabledModules(), true) && Access::allows('community.club.donor.view') && Access::allows('community.club.gift.view');
    }

    /** May the reader do it here: fund.view, fund.manage. */
    public static function allows(string $ending): bool
    {
        return CommunityAccess::allows($ending, self::MODULES);
    }

    /** The permission that counts in the open business, for vouchers and links. */
    public static function key(string $ending): string
    {
        $key = CommunityAccess::key($ending, self::MODULES);

        return $key === 'community.none' ? CommunityAccess::MODULES['M48'].'.'.$ending : $key;
    }

    /** Words of the pages: a building and a club have their own where those of a mosque do not fit (lang funds.for_building, funds.for_club, funds.for_school). @param array<string, string|int> $values */
    public static function say(string $key, array $values = [], ?string $locale = null): string
    {
        $business = CurrentBusiness::get();
        $at = $business === null ? null : self::WORDS[self::wordsOf($business)] ?? null;
        $key = $at !== null && Lang::has($own = 'funds.'.$at.'.'.$key, $locale) ? $own : 'funds.'.$key;

        if ($at !== 'for_school') {
            return (string) __($key, $values, $locale);
        }

        // Only the sentence itself: the name of a fund stays as it was written.
        $words = strtr((string) __($key, [], $locale), self::SCHOOL_WORD);

        return strtr($words, collect($values)->mapWithKeys(fn ($v, string $k) => [':'.$k => (string) $v])->all());
    }

    /** The names of all boxes, for the words of a refused form. @return array<string, string> */
    public static function fields(): array
    {
        return collect((array) __('funds.fields'))->map(fn ($words, string $key) => self::say('fields.'.$key))->all();
    }

    /** area(), asked once in a request: a page has many words. */
    private static function wordsOf(Business $business): string
    {
        $seen = 'funds.area.'.$business->getKey();
        request()->attributes->has($seen) || request()->attributes->set($seen, self::area($business));

        return (string) request()->attributes->get($seen);
    }

    /** Funds in use, in their order. @return Collection<int, Fund> */
    public static function active(Business $business): Collection
    {
        return self::on($business) ? self::query($business)->where('active', true)->get() : collect();
    }

    /** id => name for a picker, the general fund first with the key ''. Empty when nothing is kept apart. @return array<string, string> */
    public static function options(Business $business, ?string $keep = null): array
    {
        if (! self::on($business)) {
            return [];
        }

        $rows = self::query($business)->where(fn ($q) => $q->where('active', true)->when($keep !== null, fn ($w) => $w->orWhere('id', $keep)))->pluck('name', 'id')->all();

        return $rows === [] ? [] : ['' => (string) self::say('general')] + $rows;
    }

    /** All names, also of funds put away: id => name, the general one under ''. @return array<string, string> */
    public static function names(Business $business): array
    {
        return ['' => (string) self::say('general')] + self::query($business)->pluck('name', 'id')->all();
    }

    /** The name of a fund, the general one for null. */
    public static function name(?string $id): string
    {
        return $id === null ? (string) self::say('general') : (string) Fund::query()->withoutGlobalScope('business')->whereKey($id)->value('name');
    }

    /**
     * The fund a new voucher stands on; the engine asks this once. The row is
     * locked, so two payments out of one fund wait for each other.
     *
     * @param  array<string, mixed>  $header
     *
     * @throws VoucherException fund
     */
    public static function forVoucher(Business $business, string $type, array $header): ?string
    {
        $named = array_key_exists('fund_id', $header);
        $id = $named ? $header['fund_id'] : self::asked($type);

        // What is left of an advance, or goods sent back: the fund that paid.
        if (blank($id) && ! $named && filled($header['ref_voucher_id'] ?? null) && in_array($type, (array) config('hisabdali.funds.follows'), true)) {
            [$id, $named] = [Voucher::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($header['ref_voucher_id'])->value('fund_id'), true];
        }

        if (blank($id)) {
            return null;
        }

        // Two payments out of one fund wait for each other; lines that only point to it do not wait. First the fund, then the business (Posting).
        $fund = ($named || self::on($business)) && Str::isUuid($id) ? self::query($business)->whereKey($id)->lock(self::LOCK)->first() : null;

        if ($fund === null || (! $fund->active && ! $named)) {
            throw new VoucherException('fund', self::say('errors.fund'), ['field' => 'fund_id']);
        }

        return (string) $fund->getKey();
    }

    /** For a corrected voucher: the fund of the old one, unless the form says another. @return array{fund_id?: ?string} */
    public static function keep(Voucher $old): array
    {
        return request()->has('fund_id') ? [] : ['fund_id' => $old->fund_id];
    }

    /** No fund but the general one goes below zero, and zakat pays for something else only with a yes. @throws VoucherException fund_short, fund_zakat */
    public static function guard(Voucher $voucher): void
    {
        if ($voucher->fund_id !== null) {
            self::stillHolds((string) $voucher->business_id, (string) $voucher->fund_id);
            self::ask((string) $voucher->voucher_type, (string) $voucher->fund_id, $voucher->journal_entry_id);
        }
    }

    /**
     * For money that is posted without a voucher (pay and advances of staff):
     * the fund of the form as a dimension, and the same two questions after.
     * Call it inside the transaction.
     *
     * @param  Closure(array{fund_id?: string}): JournalEntry  $post
     *
     * @throws VoucherException fund, fund_short, fund_zakat
     */
    public static function posting(Business $business, string $type, Closure $post): JournalEntry
    {
        $fund = self::forVoucher($business, $type, []);
        $entry = $post($fund === null ? [] : ['fund_id' => $fund]);

        if ($fund !== null) {
            self::check((string) $business->getKey(), $fund);
            self::ask($type, $fund, (string) $entry->getKey());
        }

        return $entry;
    }

    /** The form took money of a zakat fund for something that is not zakat: is that right? The box "fund_sure" of the form says yes. @throws VoucherException fund_zakat */
    private static function ask(string $type, string $fundId, ?string $entryId): void
    {
        if ($entryId === null || self::asked($type) !== $fundId || in_array($type, (array) config('hisabdali.funds.own_yes'), true) || request()->boolean('fund_sure')
            || Fund::query()->withoutGlobalScope('business')->whereKey($fundId)->value('kind') !== Fund::ZAKAT) {
            return;
        }

        $lines = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.entry_id', $entryId)->get(['l.debit', 'l.credit', 'a.code', 'a.is_payment_account']);
        $out = $lines->where('is_payment_account', true)->sum(fn ($l) => $l->credit - $l->debit);

        if ($out > 0 && $lines->contains(fn ($l) => ! $l->is_payment_account && $l->debit > 0 && ! in_array((string) $l->code, (array) config('hisabdali.funds.zakat_heads'), true))) {
            throw new VoucherException('fund_zakat', self::say('errors.zakat', ['fund' => self::name($fundId)]), ['field' => 'fund_sure']);
        }
    }

    /** @throws VoucherException fund_short */
    public static function check(string $businessId, string $fundId): void
    {
        $left = self::money($businessId, $fundId);

        if ($left < 0) {
            throw new VoucherException('fund_short', self::say('errors.short', ['fund' => self::name($fundId), 'sum' => Money::show(-$left)]), ['field' => 'fund_id']);
        }
    }

    /**
     * All funds of a business, by id. For whoever locks the business or writes
     * two vouchers in one go: funds first, then the business, as a single
     * payment does, so that nobody waits the wrong way round.
     */
    public static function lockAll(string $businessId): void
    {
        Fund::query()->withoutGlobalScope('business')->where('business_id', $businessId)->orderBy('id')->lock(self::LOCK)->get(['id']);
    }

    /** After something was paid or taken back: at once, or at the end of a correction. @throws VoucherException fund_short */
    public static function stillHolds(string $businessId, string $fundId): void
    {
        self::$later === null ? self::check($businessId, $fundId) : self::$later[$fundId] = $businessId;
    }

    /** Batch 46: is a voucher being put right just now (taken back and written anew)? For keepers that let the other half of a pair go too. */
    public static function isCorrecting(): bool
    {
        return self::$later !== null;
    }

    /**
     * A voucher taken back and written anew in one go: the fund is asked when
     * both are done, so 1,000 that becomes 900 is not refused because the
     * 1,000 was missing for a moment. Call it inside the transaction.
     *
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T
     *
     * @throws VoucherException fund_short
     */
    public static function correcting(string $businessId, Closure $do): mixed
    {
        if (self::$later !== null) {
            return $do();
        }

        self::lockAll($businessId);
        self::$later = [];

        try {
            $done = $do();
            [$ids, self::$later] = [self::$later, null];

            foreach ($ids as $fundId => $businessId) {
                self::check($businessId, $fundId);
            }

            return $done;
        } finally {
            self::$later = null;
        }
    }

    /** What a fund holds in paisa, up to a day; null = the general fund. */
    public static function money(string $businessId, ?string $fundId, ?string $until = null): int
    {
        return self::moneys($businessId, $until)[$fundId ?? ''] ?? 0;
    }

    /** What every fund holds, the general one under ''. The sum is all the money of the business. @return array<string, int> */
    public static function moneys(string $businessId, ?string $until = null): array
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)
            ->where(fn ($q) => $q->where('a.is_payment_account', true)->orWhere('a.code', '3050'))
            ->when($until !== null, fn ($q) => $q->where('l.entry_date', '<=', $until))
            ->groupBy('l.fund_id')
            ->selectRaw('l.fund_id, sum(case when a.is_payment_account then l.debit - l.credit else l.credit - l.debit end) as sum')
            ->get()->mapWithKeys(fn ($r) => [(string) $r->fund_id => (int) $r->sum])->all();
    }

    /**
     * Funds that held less than nothing on a past day, because a cost was
     * dated before the money came: the engine only asks what a fund holds in
     * all. The general fund is left out (batch 32).
     *
     * @return array<string, array{day: string, paisa: int, until: ?string}> fund id => the first such day, how much was missing at most, and the day it was whole again
     */
    public static function belowOnDays(string $businessId, ?string $fundId = null): array
    {
        $days = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->whereNotNull('l.fund_id')->when($fundId !== null, fn ($q) => $q->where('l.fund_id', $fundId))
            ->where(fn ($q) => $q->where('a.is_payment_account', true)->orWhere('a.code', FundMoves::ACCOUNT))->groupBy('l.fund_id', 'l.entry_date')->orderBy('l.fund_id')->orderBy('l.entry_date')
            ->selectRaw('l.fund_id, l.entry_date as day, sum(sum(case when a.is_payment_account then l.debit - l.credit else l.credit - l.debit end)) over (partition by l.fund_id order by l.entry_date) as has')->get();
        $out = [];

        foreach ($days as $row) {
            $id = (string) $row->fund_id;
            $day = substr((string) $row->day, 0, 10);

            if ((int) $row->has < 0) {
                $out[$id] = ['day' => $out[$id]['day'] ?? $day, 'paisa' => max($out[$id]['paisa'] ?? 0, -(int) $row->has), 'until' => null];
            } elseif (isset($out[$id]) && $out[$id]['until'] === null) {
                $out[$id]['until'] = $day;
            }
        }

        return $out;
    }

    /** The field of the form that is being sent, for the types that take it. */
    private static function asked(string $type): ?string
    {
        if (! in_array($type, (array) config('hisabdali.funds.forms'), true)) {
            return null;
        }

        $id = request()->input('fund_id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    private static function query(Business $business)
    {
        return Fund::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->orderBy('sort')->orderBy('name');
    }
}
