<?php

namespace App\Modules\MilkRounds\Support;

use App\Models\Business;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Records;
use App\Modules\MilkCustomers\Models\MilkCustomer;
use App\Modules\MilkCustomers\Support\Customers;
use App\Modules\MilkCustomers\Support\MilkSettings;
use App\Modules\MilkCustomers\Support\Prices;
use App\Modules\MilkRounds\Models\MilkDelivery;
use App\Modules\MilkRounds\Models\MilkRoundDay;

/** M58.05 One round put together for the page: who gets how much, and how much milk there was. Reads only. Added by hand (batch 36). */
final class RoundSheet
{
    /**
     * @param  bool  $money  prices too
     * @return array<string, mixed>
     */
    public static function of(Business $b, string $day, string $time, bool $money): array
    {
        $given = MilkDelivery::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('day', $day)->get()->groupBy('time')->map(fn ($rows) => $rows->keyBy(fn (MilkDelivery $d) => (string) $d->milk_customer_id));
        $now = $given[$time] ?? collect();
        $all = Customers::all($b);
        $customers = $all->filter(fn (MilkCustomer $c) => $now->has((string) $c->getKey()) || $c->runsOn($day))->values();
        $prices = $money ? Prices::on($b, $customers, $day) : [];
        $rows = [];

        foreach ($customers as $c) {
            $id = (string) $c->getKey();
            $d = $now[$id] ?? null;
            $paused = $c->pausedOn($day);
            $usual = $c->usual($time);
            $rows[$id] = ['customer' => $c, 'now' => $d?->qty, 'start' => $d?->qty ?? ($paused ? 0.0 : $usual), 'usual' => $usual, 'paused' => $paused, 'billed' => $d?->milk_bill_id !== null,
                'typed' => $d?->price_paisa, 'note' => $d?->price_note, 'price' => $money ? ($d?->billed_price_paisa ?? $d?->price_paisa ?? $prices[$id]['paisa']) : null, 'rests' => $usual <= 0 && (float) $d?->qty <= 0];
        }

        $cows = array_column(MilkFigures::days($b, null, $day, $day), $day);
        $written = array_filter(array_column($cows, $time), fn ($v) => $v !== null);
        $waiting = self::waiting($b, $day, $time);
        $milk = $written === [] ? null : round(array_sum($written), 2);
        $round = MilkRoundDay::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('day', $day)->where('time', $time)->first();
        $today = MilkSettings::today();

        return [
            'day' => $day, 'time' => $time, 'rows' => $rows, 'customers' => $all->count(), 'round' => $round, 'written' => $now->isNotEmpty(), 'billed' => $now->contains(fn (MilkDelivery $d) => $d->milk_bill_id !== null),
            'given' => ['morning' => round((float) ($given['morning'] ?? collect())->sum('qty'), 2), 'evening' => round((float) ($given['evening'] ?? collect())->sum('qty'), 2)],
            // Milk of this time, of cows that wait, and what may be given out; null: not written yet.
            'milk' => $milk, 'waiting' => $waiting, 'apart' => $apart = round(array_sum(array_column($waiting, 'litre')), 2), 'to_give' => $milk === null ? null : round($milk - $apart, 2),
            'today' => $today, 'may' => $day <= $today && $day >= MilkSettings::firstDay(),
        ];
    }

    /**
     * Cows whose milk of this time may not be sold: in milk that day or with a
     * figure, and their days after a medicine are not over.
     *
     * @return array<string, array{name: string, until: string, litre: ?float}> by unit id
     */
    public static function waiting(Business $b, string $day, string $time): array
    {
        $days = MilkFigures::days($b, null, $day, $day);
        $cows = Cows::milking($b)->filter(fn (LivestockUnit $u) => $u->got_on->toDateString() <= $day)->keyBy(fn (LivestockUnit $u) => (string) $u->getKey());
        $more = array_diff(array_keys($days), $cows->keys()->all());
        $more === [] || $cows = $cows->union(LivestockUnit::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', $more)->with('asset')->get()->keyBy(fn (LivestockUnit $u) => (string) $u->getKey()));
        $waits = Records::waitingMany(array_map('strval', $cows->keys()->all()), $day);
        $out = [];

        foreach ($cows as $id => $cow) {
            $until = $waits['u-'.$id]['milk']['until'] ?? null;
            $until === null || $out[(string) $id] = ['name' => $cow->label(), 'until' => $until, 'litre' => $days[$id][$day][$time] ?? null];
        }

        return $out;
    }
}
