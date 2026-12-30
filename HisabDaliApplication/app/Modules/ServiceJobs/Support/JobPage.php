<?php

namespace App\Modules\ServiceJobs\Support;

use App\Modules\Items\Models\Item;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Support\BillFigures;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceJobs\Models\JobCode;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceProviders\Models\ServiceRate;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** M81.06, M81.07 What the two pages of a booking show about the job. Reads only (a code is made at its first look). Added by hand (batch 23). */
final class JobPage
{
    /** For the buyer; null when there is nothing to say. @return array<string, mixed>|null */
    public static function buyer(ServiceBooking $booking): ?array
    {
        if (! in_array($booking->state, [ServiceBooking::REQUESTED, ServiceBooking::DONE, ...ServiceBooking::GOING_ON], true)) {
            return null;
        }

        $codes = JobCode::query()->where('service_booking_id', $booking->getKey())->get()->keyBy('kind');
        $quotes = $booking->quotes()->with('lines')->get();
        $kind = $booking->state === ServiceBooking::STARTED ? JobCode::FINISH : JobCode::START;
        $code = JobCodes::forBuyer($booking, $kind);
        $waiting = $quotes->firstWhere('state', ServiceQuote::SENT);

        return [
            'kind' => $kind, 'code' => $code, 'locked' => $code !== null && JobCodes::isLocked($codes[$kind] ?? null),
            'waiting' => $waiting, 'after' => $waiting === null ? null : self::after($booking, $waiting), 'earlier' => $quotes->where('state', '!=', ServiceQuote::SENT)->values(),
            'preview' => $booking->state === ServiceBooking::STARTED ? Bills::preview($booking) : null,
            'no_show' => Jobs::maySayNoShow($booking), 'track' => self::track($booking, $codes, $quotes),
        ];
    }

    /** For the provider that has the job; null when there is nothing to say. @return array<string, mixed>|null */
    public static function provider(ServiceBooking $booking): ?array
    {
        if (! $booking->isGoingOn() && $booking->state !== ServiceBooking::DONE) {
            return null;
        }

        $kind = $booking->state === ServiceBooking::STARTED ? JobCode::FINISH : JobCode::START;
        $quotes = $booking->quotes()->with('lines')->get();
        $begun = $booking->state === ServiceBooking::STARTED;

        return [
            'kind' => $kind, 'needed' => JobCodes::needed($booking, $kind), 'locked' => JobCodes::isLocked(JobCodes::of($booking, $kind)), 'quotes' => $quotes,
            'waiting' => $quotes->firstWhere('state', ServiceQuote::SENT), 'preview' => $begun ? Bills::preview($booking) : null, 'result' => $begun ? Jobs::result($booking) : $booking->result,
        ];
    }

    /** What the form of a quote offers to pick from: the own list, and things of the stock that fit the word looked for. @return array{rates: Collection<int, ServiceRate>, stock: bool, find: string, items: Collection<int, Item>} */
    public static function picks(ServiceBooking $booking, ?string $find): array
    {
        $business = CurrentBusiness::get();
        $stock = $business !== null && Quotes::takesStock($business) && Access::allows('core.inventory.item.view');
        $find = trim((string) $find);

        return [
            'rates' => ServiceRate::query()->where('service_provider_id', $booking->service_provider_id)->orderBy('kind')->orderBy('position')->orderBy('name')->limit(60)->get(),
            'stock' => $stock, 'find' => $find,
            'items' => $stock && $find !== '' ? Quotes::items((string) $business->getKey())->search($find)->with(['baseUnit', 'stockCost'])->orderBy('name')->limit(12)->get() : collect(),
        ];
    }

    /**
     * What the buyer pays in all when they say yes to this quote, and what of it is not the quote itself.
     *
     * @return array{total: int, visit: int, base: int, fee: int, less: int, visit_off: int, no: int} no: the bill when they say no
     */
    public static function after(ServiceBooking $booking, ServiceQuote $quote): array
    {
        $now = Bills::preview($booking);
        $off = $booking->term('visit_in_quote') ? (int) $now['visit_paisa'] : 0;
        // The bill as it would be with this quote: the fee comes with the first taka there is to pay, an agreed discount (M81.16) is on the quote too.
        $then = BillFigures::work($booking, $quote);

        return ['total' => (int) $then['total_paisa'], 'visit' => (int) $then['visit_paisa'], 'base' => (int) $now['labour_paisa'] + (int) $now['parts_paisa'], 'fee' => (int) $then['service_fee_paisa'], 'less' => (int) $then['less_paisa'],
            'visit_off' => $off, 'no' => (int) $now['total_paisa']];
    }

    /**
     * The line of steps with their times.
     *
     * @param  Collection<string, JobCode>  $codes
     * @param  Collection<int, ServiceQuote>  $quotes
     * @return list<array{key: string, at: ?CarbonInterface, done: bool, now: bool, note: ?string}>
     */
    private static function track(ServiceBooking $booking, Collection $codes, Collection $quotes): array
    {
        $begun = $booking->started_at !== null;
        $without = fn (string $kind) => ($row = $codes[$kind] ?? null)?->skipped_key === null ? null : __('service_job.track.without_code', ['why' => __('service_job.without.'.$row->skipped_key).($row->skipped_why === null ? '' : ' ('.$row->skipped_why.')')]);
        $quote = $quotes->last();
        $bill = $booking->state === ServiceBooking::DONE ? $booking->bills()->where('kind', ServiceBill::WORK)->first() : null;
        $steps = [
            ['sent', $booking->asks->last()?->asked_at ?? $booking->created_at, true, null],
            ['confirmed', $booking->confirmed_at, $booking->state !== ServiceBooking::REQUESTED, null],
            ['on_the_way', $booking->on_the_way_at, $booking->on_the_way_at !== null || $begun, null],
            ['started', $booking->started_at, $begun, $without(JobCode::START)],
        ];

        if ($quote !== null || $booking->price_type === 'visit_quote') {
            $steps[] = ['quote', $quote?->answered_at ?? $quote?->sent_at, $quote !== null && $quote->state !== ServiceQuote::SENT, $quote === null ? null : __('service_job.track.quotes.'.$quote->state)];
        }

        $steps[] = ['done', $booking->done_at, $booking->state === ServiceBooking::DONE, $without(JobCode::FINISH)];
        $steps[] = ['bill', $bill?->issued_at, $bill !== null, null];
        $last = collect($steps)->reverse()->first(fn (array $s) => $s[2])[0];

        return array_map(fn (array $s) => ['key' => $s[0], 'at' => $s[1], 'done' => $s[2], 'now' => $s[0] === $last, 'note' => $s[3]], $steps);
    }
}
