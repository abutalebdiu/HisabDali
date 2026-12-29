<?php

namespace App\Modules\EventCosts\Support;

use App\Models\Business;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventCosts\Models\EventBuyRow;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M68.04 What is to be bought before an event: words and quantity, ticked when it is there; no sum is guessed. The only writer of event_buy_rows. Added by hand (batch 40). */
final class BuyList
{
    /** @return Collection<int, EventBuyRow> */
    public static function of(EventBooking $booking): Collection
    {
        return EventBuyRow::query()->withoutGlobalScope('business')->where('operation_id', $booking->operation_id)->orderBy('sort')->orderBy('created_at')->orderBy('id')->get();
    }

    /**
     * The list as it stands on the page: rows that are there with their tick, new ones at the end; a row whose words were emptied goes.
     *
     * @param  array<string, array{words?: ?string, qty?: ?string, bought?: mixed}>  $rows  row id => what is written
     * @param  list<array{words?: ?string, qty?: ?string}>  $new
     *
     * @throws EventCostException list_full
     */
    public static function save(EventBooking $booking, array $rows, array $new, string $userId): void
    {
        DB::transaction(function () use ($booking, $rows, $new, $userId) {
            Costs::lock((string) $booking->business_id);
            $have = self::of($booking);

            foreach ($have as $row) {
                $said = $rows[(string) $row->getKey()] ?? null;

                if ($said === null) {
                    continue; // written by somebody else meanwhile
                }
                if (blank($said['words'] ?? null)) {
                    $row->delete();

                    continue;
                }

                $bought = ! empty($said['bought']);
                $row->forceFill(['words' => $said['words'], 'qty' => $said['qty'] ?? null] + ($bought === ($row->bought_at !== null) ? [] : ['bought_at' => $bought ? now() : null, 'bought_by' => $bought ? $userId : null]))->save();
            }

            self::add($booking, $new);
        });
    }

    /** The list of an older event, all of it still to buy; what stands here already is not written twice. @throws EventCostException list_empty, list_full */
    public static function copy(EventBooking $from, EventBooking $to): int
    {
        return DB::transaction(function () use ($from, $to) {
            Costs::lock((string) $to->business_id);
            $have = self::of($to)->map(fn (EventBuyRow $r) => mb_strtolower($r->words))->all();
            $rows = self::of($from)->reject(fn (EventBuyRow $r) => in_array(mb_strtolower($r->words), $have, true));
            $rows->isEmpty() && throw new EventCostException('list_empty', [], 'from');
            self::add($to, $rows->map(fn (EventBuyRow $r) => ['words' => $r->words, 'qty' => $r->qty])->values()->all());

            return $rows->count();
        });
    }

    /** Older events with a list, the latest first. @return array<string, string> operation id => label */
    public static function older(Business $business, EventBooking $but): array
    {
        return EventBooking::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKeyNot($but->getKey())->whereIn('operation_id', EventBuyRow::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->select('operation_id'))
            ->orderByDesc('event_on')->limit(50)->get()->mapWithKeys(fn (EventBooking $b) => [(string) $b->getKey() => $b->event_on->format('d-m-Y').' · '.$b->title])->all();
    }

    /** @param list<array{words?: ?string, qty?: ?string}> $new */
    private static function add(EventBooking $booking, array $new): void
    {
        $new = array_values(array_filter($new, fn (array $r) => filled($r['words'] ?? null)));
        $last = (int) EventBuyRow::query()->withoutGlobalScope('business')->where('operation_id', $booking->operation_id)->max('sort');
        EventBuyRow::query()->withoutGlobalScope('business')->where('operation_id', $booking->operation_id)->count() + count($new) > (int) CostSettings::get('buy_max') && throw new EventCostException('list_full', [], 'form');

        foreach ($new as $i => $r) {
            (new EventBuyRow)->forceFill(['business_id' => $booking->business_id, 'operation_id' => $booking->operation_id, 'sort' => $last + $i + 1, 'words' => mb_substr(Str::squish((string) $r['words']), 0, 80), 'qty' => filled($r['qty'] ?? null) ? mb_substr(Str::squish((string) $r['qty']), 0, 40) : null])->save();
        }
    }
}
