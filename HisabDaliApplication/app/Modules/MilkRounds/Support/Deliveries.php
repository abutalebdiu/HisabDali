<?php

namespace App\Modules\MilkRounds\Support;

use App\Models\Business;
use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\LivestockBooks\Support\KeptMilk;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use App\Modules\MilkCustomers\Models\MilkCustomer;
use App\Modules\MilkCustomers\Support\Customers;
use App\Modules\MilkCustomers\Support\MilkException;
use App\Modules\MilkCustomers\Support\MilkSettings;
use App\Modules\MilkCustomers\Support\Prices;
use App\Modules\MilkRounds\Models\MilkDelivery;
use App\Modules\MilkRounds\Models\MilkRoundDay;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M58.05 The milk given on the round: the only writer of milk_deliveries (but
 * for the two columns of a bill) and of milk_round_days.
 *
 *  - Only what was changed on the page is touched. A page that was open while
 *    somebody else wrote the same customer is refused and shows what stands.
 *  - Milk that is on a bill is closed; the bill has to be taken back first.
 *  - Everything is done while the business is held, as a price and a bill are.
 *
 * Added by hand (batch 36).
 */
final class Deliveries
{
    /** Litres given to customers by day, only days with some. @return array<string, float> */
    public static function given(Business $b, string $from, string $to): array
    {
        return DB::table('milk_deliveries')->where('business_id', $b->getKey())->whereBetween('day', [$from, $to])->where('qty', '>', 0)->groupBy('day')->orderBy('day')->selectRaw('day, sum(qty) as litre')->get()
            ->mapWithKeys(fn (object $r) => [substr((string) $r->day, 0, 10) => (float) $r->litre])->all();
    }

    /** Milk that was given, with "price" and "paisa" of each row (Prices): the base of every sum. Rows are "d". */
    public static function priced(Business $b): Builder
    {
        return DB::table('milk_deliveries as d')->where('d.business_id', $b->getKey())->where('d.qty', '>', 0)->selectRaw('d.id, d.milk_customer_id, d.day, d.time, d.qty, d.price_note, d.milk_bill_id, '.Prices::LITRE.' as price, '.Prices::PAISA.' as paisa');
    }

    /**
     * @param  array<string, ?float>  $litres  by customer id; null counts as 0
     * @param  array<string, ?float>  $was  what stood on the page; null: nothing was written yet
     * @param  array<string, array{paisa: ?int, note: ?string}>|null  $prices  a price for this milk alone; null: the page had no such fields
     * @param  array<string, array{paisa: ?int, note: ?string}>  $pricesWas
     * @param  array{answer: ?string, reason: ?string}  $wait  about the milk of cows in their days after a medicine: kept, or mixed and why
     * @return int customers whose milk was written or changed
     *
     * @throws MilkException day_old, day_later, stranger, billed, changed, wait, wait_reason
     */
    public static function write(Business $b, string $day, string $time, array $litres, array $was, ?array $prices, array $pricesWas, array $wait, ?string $userId): int
    {
        in_array($time, MilkFigures::TIMES, true) || throw new \InvalidArgumentException("No such time: {$time}");
        self::checkDay($day);

        return DB::transaction(function () use ($b, $day, $time, $litres, $was, $prices, $pricesWas, $wait, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $now = MilkDelivery::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('day', $day)->where('time', $time)->lockForUpdate()->get()->keyBy(fn (MilkDelivery $d) => (string) $d->milk_customer_id);
            $customers = Customers::all($b)->keyBy(fn (MilkCustomer $c) => (string) $c->getKey());
            $write = [];
            $late = ['billed' => [], 'changed' => []];

            foreach ($litres as $id => $qty) {
                $c = $customers[$id] ?? null;
                $row = $now[$id] ?? null;

                if ($c === null || ($row === null && ! $c->runsOn($day))) {
                    throw new MilkException('stranger', [], 'milk');
                }

                $qty = round((float) $qty, 2);
                $before = $was[$id] ?? null;
                $price = $prices === null || ! array_key_exists($id, $prices) || self::samePrice($prices[$id], $pricesWas[$id] ?? null) ? null : $prices[$id];
                $typed = $before === null || ! self::same($qty, $before);

                if (($row !== null && ! $typed && $price === null) || ($row !== null && self::same($row->qty, $qty) && $price === null)) {
                    continue;
                }
                if ($row?->milk_bill_id !== null) {
                    $late['billed'][] = $c->party->name;

                    continue;
                }
                // Somebody wrote him while this page was open.
                if ($typed && $row !== null && ($before === null || ! self::same($row->qty, $before)) && ! self::same($row->qty, $qty)) {
                    $late['changed'][] = $c->party->name;

                    continue;
                }

                $write[$id] = ['qty' => $typed || $row === null ? $qty : $row->qty] + ($price === null ? [] : ['price_paisa' => $price['paisa'], 'price_note' => $price['paisa'] === null ? null : ($price['note'] ?: null)]);
            }

            foreach ($late as $why => $names) {
                $names === [] || throw new MilkException($why, ['names' => implode(', ', $names)], 'milk');
            }

            $after = $now->map(fn (MilkDelivery $d) => $d->qty)->all();
            // What somebody wrote before and is put right now: who looks later sees from what to what (customer id => litres).
            $changed = array_filter(array_map(fn ($id) => isset($after[$id]) && (float) $after[$id] !== (float) $write[$id]['qty'] ? [(float) $after[$id], (float) $write[$id]['qty']] : null, array_combine(array_keys($write), array_keys($write))));

            foreach ($write as $id => $values) {
                $row = $now[$id] ?? (new MilkDelivery)->forceFill(['business_id' => $b->getKey(), 'milk_customer_id' => $id, 'day' => $day, 'time' => $time, 'created_by' => $userId]);
                $row->forceFill($values + ['updated_by' => $userId])->save();
                $after[$id] = $values['qty'];
            }

            self::asked($b, $day, $time, array_sum($after) > 0, $now->contains(fn (MilkDelivery $d) => $d->milk_bill_id !== null), $wait, $userId);

            if ($write !== []) {
                Audit::record('agri.livestock.milk.round.written', $b, summary: (string) __('milk_rounds.audit.written', ['time' => __('dairy_milk.times.'.$time, [], 'bn'), 'day' => Display::date(CarbonImmutable::parse($day)), 'n' => Display::number(count($write)), 'sum' => Display::quantity(round(array_sum($after), 2))], 'bn'),
                    meta: ['day' => $day, 'time' => $time, 'customers' => count($write), 'litres' => round(array_sum($after), 2), 'put_right' => count(array_filter(array_keys($write), fn ($id) => isset($now[$id]))), 'own_price' => count(array_filter($write, fn ($w) => isset($w['price_paisa'])))] + ($changed === [] ? [] : ['changed' => $changed]), business: $b);
            }

            return count($write);
        });
    }

    /** @throws MilkException day_later, day_old */
    public static function checkDay(string $day): void
    {
        if ($day > MilkSettings::today()) {
            throw new MilkException('day_later', [], 'day');
        }
        if ($day < MilkSettings::firstDay()) {
            throw new MilkException('day_old', ['n' => Display::number(MilkSettings::get('back_days'))], 'day');
        }
    }

    // ------------------------------------------------------------------ steps

    /**
     * Cows whose milk may not be sold yet: he has to say that it was kept
     * apart, or that it was mixed and why. What was said stands while some of
     * this milk is on a bill.
     *
     * @param  array{answer: ?string, reason: ?string}  $wait
     */
    private static function asked(Business $b, string $day, string $time, bool $given, bool $billed, array $wait, ?string $userId): void
    {
        $round = MilkRoundDay::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('day', $day)->where('time', $time)->first()
            ?? (new MilkRoundDay)->forceFill(['business_id' => $b->getKey(), 'day' => $day, 'time' => $time, 'created_by' => $userId]);
        $cows = RoundSheet::waiting($b, $day, $time);
        $answer = $billed && $round->wait !== null ? $round->wait : (in_array($wait['answer'] ?? null, [MilkRoundDay::KEPT, MilkRoundDay::MIXED], true) ? $wait['answer'] : $round->wait);
        $new = $answer !== $round->wait || ($answer === MilkRoundDay::MIXED && ! $billed && filled($wait['reason'] ?? null) && $wait['reason'] !== $round->wait_reason);

        if ($cows === []) {
            // Nobody waits any more (a medicine was put right): nothing is said about nobody.
            $round->wait === null || KeptMilk::clear($b, $day, $time);
            $round->forceFill(['wait' => null, 'wait_reason' => null])->save();

            return;
        }
        if ($answer === null) {
            if ($given) {
                throw new MilkException('wait', ['who' => implode(', ', array_column($cows, 'name'))], 'wait');
            }

            $round->save();

            return;
        }

        $reason = $answer === MilkRoundDay::MIXED ? trim((string) (($wait['reason'] ?? null) ?: $round->wait_reason)) : null;

        if ($answer === MilkRoundDay::MIXED && mb_strlen((string) $reason) < (int) LivestockBooksSettings::get('reason_min')) {
            throw new MilkException('wait_reason', [], 'wait_reason');
        }

        $round->forceFill(['wait' => $answer, 'wait_reason' => $reason === null ? null : mb_substr($reason, 0, 200)])->save();
        KeptMilk::clear($b, $day, $time, $answer === MilkRoundDay::KEPT ? array_keys($cows) : []);
        $answer === MilkRoundDay::KEPT && KeptMilk::mark($b, array_keys($cows), $day, [$time], $userId);

        if ($new) {
            Audit::record('agri.livestock.milk.round.waited', $b, summary: (string) __('milk_rounds.audit.wait_'.$answer, ['who' => implode(', ', array_column($cows, 'name')), 'day' => Display::date(CarbonImmutable::parse($day)), 'time' => __('dairy_milk.times.'.$time, [], 'bn')], 'bn'), meta: array_filter(['day' => $day, 'time' => $time, 'wait' => $answer, 'reason' => $reason]), business: $b);
        }
    }

    private static function same(?float $a, ?float $b): bool
    {
        return $a === null || $b === null ? $a === $b : abs($a - $b) < 0.0055;
    }

    /** @param array{paisa: ?int, note: ?string}|null $a @param array{paisa: ?int, note: ?string}|null $b */
    private static function samePrice(?array $a, ?array $b): bool
    {
        return ($a['paisa'] ?? null) === ($b['paisa'] ?? null) && (($a['note'] ?? null) ?: null) === (($b['note'] ?? null) ?: null);
    }
}
