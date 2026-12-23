<?php

namespace App\Modules\FreeMoney\Support;

use App\Models\Business;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeInvoices\Models\FreeReceipt;
use App\Modules\FreeMoney\Models\FreeRate;
use App\Modules\FreeMoney\Models\FreeWithdrawal;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Fx;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M47.03 Taka for one unit of foreign money: what the person wrote down for
 * a day, and what invoices, receipts and withdrawals were booked with. Only
 * typed, never fetched. A page may propose last() and says its day. Added by
 * hand (batch 29).
 */
final class Rates
{
    /** One rate for a currency and day; the same day again replaces it. */
    public static function note(Business $business, string $currency, string $day, string $rate, ?string $source, string $userId): FreeRate
    {
        ($currency !== Fx::TAKA && isset(Fx::currencies()[$currency])) || Wallets::refuse('currency', [], 'currency');

        return DB::transaction(function () use ($business, $currency, $day, $rate, $source, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['free.rate:'.$business->getKey()]);
            $row = FreeRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('currency', $currency)->where('on_day', $day)->first();
            $was = $row?->plain();
            $row ??= (new FreeRate)->forceFill(['business_id' => $business->getKey(), 'currency' => $currency, 'on_day' => $day]);
            $row->forceFill(['rate' => $rate, 'source' => $source, 'created_by' => $userId])->save();
            $was !== Fx::clean($rate) && Audit::record('service.freelance.rate.noted', $row, summary: __('free_money.audit.rate', ['currency' => $currency, 'day' => Fmt::date($day)], 'bn'), changes: Audit::compare(['rate' => $was], ['rate' => Fx::clean($rate)]), business: $business);

            return $row;
        });
    }

    public static function forget(FreeRate $rate): void
    {
        Audit::record('service.freelance.rate.removed', $rate, summary: __('free_money.audit.rate_removed', ['currency' => $rate->currency, 'day' => Display::date($rate->on_day)], 'bn'));
        $rate->delete();
    }

    /** The newest rate of a currency, to propose in a form. @return array{rate: string, day: string, from: string}|null */
    public static function last(Business $business, string $currency): ?array
    {
        return self::rows($business, $currency, 1)->first();
    }

    /**
     * Written down and used, the newest first.
     *
     * @return Collection<int, array{day: string, currency: string, rate: string, from: string, words: ?string, link: ?string, row: ?FreeRate}> from: typed, invoice, receipt, withdrawal
     */
    public static function rows(Business $business, ?string $currency = null, int $limit = 100): Collection
    {
        $id = $business->getKey();
        $today = FreeSettings::today();
        $of = fn ($query, string $day) => $query->withoutGlobalScope('business')->where('business_id', $id)->when($currency !== null && $day !== 'came_on', fn ($q) => $q->where('currency', $currency))->where($day, '<=', $today)->orderByDesc($day)->orderByDesc('created_at')->limit($limit)->get();
        $row = fn (string $from, string $day, string $money, string $rate, ?string $words, ?string $link, ?FreeRate $typed = null) => ['day' => $day, 'currency' => $money, 'rate' => Fx::clean($rate), 'from' => $from, 'words' => $words, 'link' => $link, 'row' => $typed];

        return collect()
            ->concat($of(FreeRate::query(), 'on_day')->map(fn (FreeRate $r) => $row('typed', $r->on_day->toDateString(), $r->currency, (string) $r->rate, $r->source, null, $r)))
            ->concat($of(FreeWithdrawal::query()->where('state', FreeWithdrawal::ARRIVED)->whereNotNull('account_id')->whereHas('wallet', fn ($q) => $q->when($currency !== null, fn ($q) => $q->where('currency', $currency))->where('currency', '<>', Fx::TAKA))->with('wallet'), 'came_on')
                ->map(fn (FreeWithdrawal $w) => $row('withdrawal', $w->came_on->toDateString(), $w->wallet->currency, (string) Withdrawals::rate($w), $w->wallet->name, route('panel.free_wallets.withdrawals.show', $w))))
            ->concat($of(FreeReceipt::query()->standing()->where('kind', FreeReceipt::PAYMENT)->whereNotNull('rate')->where('currency', '<>', Fx::TAKA), 'day')
                ->map(fn (FreeReceipt $r) => $row('receipt', $r->day->toDateString(), $r->currency, (string) $r->rate, null, route('panel.free_invoices.receipts.show', $r))))
            ->concat($of(FreeInvoice::query()->where('state', 'issued')->whereNotNull('rate')->where('currency', '<>', Fx::TAKA), 'issued_on')
                ->map(fn (FreeInvoice $i) => $row('invoice', $i->issued_on->toDateString(), $i->currency, (string) $i->rate, null, route('panel.free_invoices.show', $i))))
            ->sortByDesc('day')->take($limit)->values();
    }
}
