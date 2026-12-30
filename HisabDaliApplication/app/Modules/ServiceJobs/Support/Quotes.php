<?php

namespace App\Modules\ServiceJobs\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\BookingNotices;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Support\ServiceSmsSender;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceJobs\Models\ServiceQuoteLine;
use App\Modules\ServiceOffices\Support\OfficeNotices;
use App\Modules\ServiceOffices\Support\OfficeRequests;
use App\Modules\ServiceProviders\Models\ServiceRate;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use App\Support\Fields\CustomFields;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M81.07 What the provider asks for the work after looking at it, or for more
 * work and parts on any job: labour and parts on lines of their own. Written
 * only here.
 *
 *     sent ─the buyer─▶ approved | refused
 *       └─the provider─▶ taken_back      └─the job ended─▶ lapsed
 *
 * - From the start of the work until its end, one at a time. A sent quote is
 *   never changed: it is taken back and another one is sent.
 * - Only the buyer, signed in, says yes. Nobody does it for them.
 * - The admin's limits of prices (PriceLimits) hold for the prices that are
 *   shown before booking, not for a quote: what is broken is seen at the door.
 *
 * Everything under the lock of the booking. Added by hand (batch 23).
 */
final class Quotes
{
    /**
     * The same form_key again gives the first one back.
     *
     * @param  list<array{kind: string, name: string, unit?: ?string, qty: string, unit_paisa: int, service_rate_id?: ?string, item_id?: ?string}>  $lines  kind: labour or part
     *
     * @throws JobException|BookingException
     */
    public static function send(string $businessId, string $number, User $by, array $lines, ?string $note, string $formKey): ServiceQuote
    {
        return DB::transaction(function () use ($businessId, $number, $by, $lines, $note, $formKey) {
            $booking = Bookings::lock(Bookings::asked($businessId, $number));
            $have = ServiceQuote::query()->where('form_key', $formKey)->first();

            if ($have !== null) {
                return (string) $have->service_booking_id === (string) $booking->getKey() && (string) $booking->business_id === $businessId ? $have : throw new JobException('again');
            }

            Bookings::lockAsked($businessId, $number, ServiceBooking::STARTED, before: false);
            self::waiting($booking) === null || throw new JobException('quote_waits', field: 'quote');
            $last = (int) $booking->quotes()->max('no');
            $last < ($most = (int) BookingRules::get('quotes_max')) || throw new JobException('quotes_max', ['count' => Display::number($most)], 'quote');
            $rows = self::rows($booking, $businessId, $lines);
            $sum = fn (string $kind) => array_sum(array_map(fn (array $r) => $r['kind'] === $kind ? $r['amount_paisa'] : 0, $rows));
            [$labour, $parts] = [$sum('labour'), $sum('part')];
            $labour + $parts > 0 || throw new JobException('quote_empty', field: 'lines');
            $labour + $parts <= ($top = (int) BookingRules::get('quote_most')) || throw new JobException('quote_most', ['most' => Money::show($top)], 'lines');

            $quote = (new ServiceQuote)->forceFill([
                'service_booking_id' => $booking->getKey(), 'no' => $last + 1, 'state' => ServiceQuote::SENT, 'labour_paisa' => $labour, 'parts_paisa' => $parts, 'total_paisa' => $labour + $parts,
                'note' => blank($note) ? null : $note, 'sent_at' => now(), 'sent_by' => $by->getKey(), 'form_key' => $formKey,
            ]);
            $quote->save();

            foreach ($rows as $i => $row) {
                (new ServiceQuoteLine)->forceFill($row + ['service_quote_id' => $quote->getKey(), 'position' => $i])->save();
            }

            Bookings::step($booking, 'quote_sent', 'provider', $booking->provider_name, (string) $by->getKey());
            Bookings::audit($booking, 'quote_sent', $businessId, ['quote' => $quote->no, 'total_paisa' => $quote->total_paisa]);
            $amount = ['amount' => fn () => Money::show($quote->total_paisa)];
            DB::afterCommit(function () use ($booking, $quote, $amount) {
                BookingNotices::buyer($booking, 'service_job.notice.buyer.quote', (string) $quote->getKey(), $amount);
                OfficeNotices::quote($booking, $quote);
                ServiceSmsSender::buyer($booking, 'quote', (string) $quote->getKey(), 'service_job.sms.quote', $amount);
            });

            return $quote;
        });
    }

    /** The provider takes it back, to send another one. @throws JobException|BookingException */
    public static function takeBack(string $businessId, string $number, User $by, string $quoteId): ServiceQuote
    {
        return DB::transaction(function () use ($businessId, $number, $by, $quoteId) {
            [$booking] = Bookings::lockAsked($businessId, $number, ServiceBooking::STARTED, before: false);
            $quote = self::take($booking, $quoteId, ServiceQuote::TAKEN_BACK);

            if ($quote->state === ServiceQuote::SENT) {
                $quote->forceFill(['state' => ServiceQuote::TAKEN_BACK, 'answered_at' => now(), 'answered_by' => $by->getKey()])->save();
                Bookings::step($booking, 'quote_taken_back', 'provider', $booking->provider_name, (string) $by->getKey());
                Bookings::audit($booking, 'quote_taken_back', $businessId, ['quote' => $quote->no, 'total_paisa' => $quote->total_paisa]);
                DB::afterCommit(fn () => BookingNotices::buyer($booking, 'service_job.notice.buyer.quote_taken_back', (string) $quote->getKey()));
            }

            return $quote;
        });
    }

    /** @throws JobException|BookingException */
    public static function approve(User $user, string $number, string $quoteId): ServiceQuote
    {
        return self::answer($user, $number, $quoteId, ServiceQuote::APPROVED, null);
    }

    /** @throws JobException|BookingException */
    public static function refuse(User $user, string $number, string $quoteId, ?string $note = null): ServiceQuote
    {
        return self::answer($user, $number, $quoteId, ServiceQuote::REFUSED, $note);
    }

    /** Those the buyer said yes to, with their lines, in their order. @return Collection<int, ServiceQuote> */
    public static function approved(ServiceBooking $booking): Collection
    {
        return $booking->quotes()->where('state', ServiceQuote::APPROVED)->with('lines')->get();
    }

    public static function hasApproved(ServiceBooking $booking): bool
    {
        return $booking->quotes()->where('state', ServiceQuote::APPROVED)->exists();
    }

    /** The one that waits for the buyer. */
    public static function waiting(ServiceBooking $booking): ?ServiceQuote
    {
        return $booking->quotes()->where('state', ServiceQuote::SENT)->with('lines')->first();
    }

    /** The job ended, and nobody had answered: it can no longer be approved. With the booking locked. @param bool $all the approved ones too: another provider will come, with prices of its own */
    public static function lapse(ServiceBooking $booking, bool $all = false): void
    {
        ServiceQuote::query()->where('service_booking_id', $booking->getKey())->whereIn('state', $all ? [ServiceQuote::SENT, ServiceQuote::APPROVED] : [ServiceQuote::SENT])->update(['state' => ServiceQuote::LAPSED, 'updated_at' => now()]);
    }

    /** M01.05 What the person wrote goes; the figures stay with the bill. @param Builder|\Illuminate\Database\Eloquent\Builder $bookings a query for their ids */
    public static function forget(Builder $bookings): void
    {
        ServiceQuote::query()->whereIn('service_booking_id', $bookings)->update(['answer_note' => null, 'answered_by' => null]);
    }

    /** Things of the own stock can stand on a quote: the business has M09 on. */
    public static function takesStock(Business $business): bool
    {
        return in_array('M09', CustomFields::modulesOn($business), true);
    }

    /** What can be a part out of the own stock. */
    public static function items(string $businessId): \Illuminate\Database\Eloquent\Builder
    {
        return Item::withoutGlobalScope('business')->where('business_id', $businessId)->where('status', Item::ACTIVE)->where('item_type', '!=', 'service');
    }

    // -------------------------------------------------------------- inside

    private static function answer(User $user, string $number, string $quoteId, string $to, ?string $note): ServiceQuote
    {
        return DB::transaction(function () use ($user, $number, $quoteId, $to, $note) {
            // M81.16 (batch 48): for an office, by somebody who may say yes there.
            $booking = Bookings::lock(OfficeRequests::forQuote($user, $number, $quoteId, $to === ServiceQuote::APPROVED));
            $quote = self::take($booking, $quoteId, $to);

            if ($quote->state === $to) {
                return $quote;
            }

            Bookings::must($booking, [ServiceBooking::STARTED], before: false);
            $quote->forceFill(['state' => $to, 'answered_at' => now(), 'answered_by' => $user->getKey(), 'answer_note' => blank($note) ? null : $note])->save();
            $yes = $to === ServiceQuote::APPROVED;
            $action = $yes ? 'quote_approved' : 'quote_refused';
            Bookings::step($booking, $action, 'buyer', null, (string) $user->getKey());
            // The log of the business would keep the buyer's name for good: this row is HisabDali's own. The business has the quote itself.
            Audit::record('commerce.service.booking.'.$action, $booking, summary: __('service_booking.audit.'.$action, ['number' => $booking->number, 'service' => (string) (((array) $booking->service_name)['bn'] ?? '')], 'bn'),
                meta: ['quote' => $quote->no, 'total_paisa' => $quote->total_paisa], business: false);
            DB::afterCommit(fn () => BookingNotices::provider($booking, 'service_job.notice.provider.'.($yes ? 'quote_yes' : 'quote_no'), (string) $booking->business_id, (string) $quote->getKey(), ['amount' => fn () => Money::show($quote->total_paisa)]));

            return $quote;
        });
    }

    /** The quote as it is under the lock of its booking: it waits, or it is already what it shall be. */
    private static function take(ServiceBooking $booking, string $quoteId, string $to): ServiceQuote
    {
        $quote = ServiceQuote::query()->where('service_booking_id', $booking->getKey())->whereKey($quoteId)->lockForUpdate()->firstOrFail();

        return in_array($quote->state, [ServiceQuote::SENT, $to], true) ? $quote : throw new JobException('quote_gone', field: 'quote');
    }

    /** @param list<array<string, mixed>> $lines @return list<array<string, mixed>> */
    private static function rows(ServiceBooking $booking, string $businessId, array $lines): array
    {
        $lines !== [] || throw new JobException('quote_empty', field: 'lines');
        count($lines) <= ($most = (int) BookingRules::get('quote_lines')) || throw new JobException('quote_lines', ['count' => Display::number($most)], 'lines');
        $ids = fn (string $key) => array_values(array_filter(array_column($lines, $key)));
        $rates = ServiceRate::query()->where('service_provider_id', $booking->service_provider_id)->whereKey($ids('service_rate_id'))->get()->keyBy(fn (ServiceRate $r) => (string) $r->getKey());
        $items = $ids('item_id') === [] ? collect() : self::items($businessId)->whereKey($ids('item_id'))->get()->keyBy(fn (Item $i) => (string) $i->getKey());

        if ($items->isNotEmpty() && ! self::takesStock(Business::query()->findOrFail($businessId))) {
            throw new JobException('no_stock', field: 'lines');
        }

        return array_values(array_map(function (array $l) use ($rates, $items) {
            $item = ($l['item_id'] ?? null) === null ? null : ($items[(string) $l['item_id']] ?? throw new JobException('item_gone', ['name' => (string) $l['name']], 'lines'));
            $qty = Num::parse($l['qty'], Num::QTY);
            $qty > 0 && (int) $l['unit_paisa'] >= 0 && in_array($l['kind'], ServiceRate::KINDS, true) || throw new JobException('again', field: 'lines');

            return [
                // A thing out of the stock is a part, whatever the form said.
                'kind' => $item === null ? $l['kind'] : 'part', 'name' => mb_substr((string) $l['name'], 0, 100), 'unit' => blank($l['unit'] ?? null) ? null : mb_substr((string) $l['unit'], 0, 30),
                'qty' => Num::format($qty, Num::QTY), 'unit_paisa' => (int) $l['unit_paisa'], 'amount_paisa' => Num::mulDiv($qty, (int) $l['unit_paisa'], 1000),
                'service_rate_id' => ($rates[(string) ($l['service_rate_id'] ?? '')] ?? null)?->getKey(), 'item_id' => $item?->getKey(),
            ];
        }, $lines));
    }
}
