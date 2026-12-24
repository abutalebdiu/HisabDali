<?php

namespace App\Modules\Funds\Support;

use App\Models\Business;
use App\Models\JournalEntry;
use App\Models\Voucher;
use App\Modules\Funds\Models\Fund;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherException;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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
 * goes through posting(). Only a mosque (M48 on) has funds.
 *
 * Added by hand (batch 30).
 */
final class Funds
{
    /** How the row of a fund is locked. */
    public const LOCK = 'for no key update';

    /** @var array<string, string>|null fund id => business id, of money taken back while a voucher is corrected; null = nothing is being corrected */
    private static ?array $later = null;

    public static function on(Business $business): bool
    {
        return in_array('M48', $business->enabledModules(), true);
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

        return $rows === [] ? [] : ['' => (string) __('funds.general')] + $rows;
    }

    /** All names, also of funds put away: id => name, the general one under ''. @return array<string, string> */
    public static function names(Business $business): array
    {
        return ['' => (string) __('funds.general')] + self::query($business)->pluck('name', 'id')->all();
    }

    /** The name of a fund, the general one for null. */
    public static function name(?string $id): string
    {
        return $id === null ? (string) __('funds.general') : (string) Fund::query()->withoutGlobalScope('business')->whereKey($id)->value('name');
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
            throw new VoucherException('fund', __('funds.errors.fund'), ['field' => 'fund_id']);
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
            throw new VoucherException('fund_zakat', __('funds.errors.zakat', ['fund' => self::name($fundId)]), ['field' => 'fund_sure']);
        }
    }

    /** @throws VoucherException fund_short */
    public static function check(string $businessId, string $fundId): void
    {
        $left = self::money($businessId, $fundId);

        if ($left < 0) {
            throw new VoucherException('fund_short', __('funds.errors.short', ['fund' => self::name($fundId), 'sum' => Money::show(-$left)]), ['field' => 'fund_id']);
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
