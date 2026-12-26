<?php

namespace App\Modules\PoultrySales\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Models\LivestockTradeLine;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\PoultryEggs\Support\EggSettings;
use App\Modules\PoultryEggs\Support\EggStore;
use App\Modules\PoultryEggs\Support\PoultryException;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\PoultrySales\Models\PoultrySale;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M57.04 Selling eggs, birds, litter and empty bags of a poultry farm: counts
 * and prices as the farmer says them, and the only writer of poultry_sales.
 * Money, birds and the days after a medicine are LivestockBooks\Support\Trades.
 *
 *  - Eggs in hand are looked at under a lock; selling more than the records
 *    know needs a tick (more_ok).
 *  - Eggs of all flocks together are shared over them by what was picked up
 *    since the last sale of eggs (Shares).
 *  - What the paikar took off makes the price smaller; the weight that left
 *    the shed stays whole, so that feed for a kilo comes out right.
 *  - Lock order: the business, then the unit.
 *
 * Added by hand (batch 35).
 */
final class FarmSales
{
    public const WHATS = ['eggs', 'birds', 'litter', 'bags', 'other'];

    /** Units litter and other things are counted in. */
    public const UNITS = ['litter' => ['bag', 'kg', 'maund', 'trip'], 'bags' => ['piece'], 'other' => ['kg', 'piece', 'bag', 'maund', 'trip', 'litre']];

    /**
     * $data: form_key, what, done_on, batch_id (null: all together, or none), party_id or party_name, pay (now|part|due), paid_paisa,
     * payment_account_id, commission_paisa, transport_paisa, wait_ok, wait_reason, note, rate_paisa, price_by, cut_paisa, cut_note;
     *  eggs    count, count_unit (tray|dozen|hali|hundred|piece), loose, shared_from (null: worked out), more_ok
     *  birds   heads, kg, cut_kg, price_by kg|piece|all
     *  others  count, count_unit, name (of other), price_by unit|all
     *
     * @param  array<string, mixed>  $data
     *
     * @throws PoultryException flock, count, rate, cut, hand
     * @throws LivestockBooksException
     */
    public static function write(Business $business, array $data, ?string $userId): LivestockTrade
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            EggStore::lock($business);
            $again = LivestockTrade::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $what = (string) $data['what'];
            $flock = filled($data['batch_id'] ?? null) ? Flocks::find($business, (string) $data['batch_id']) : null;

            if ($what === 'birds' && $flock === null) {
                throw new PoultryException('poultry_sales.errors.flock', [], 'of');
            }

            $amount = self::amount($data);
            $from = null;

            if ($what === 'eggs') {
                self::enough($business, self::pieces($data), $data);
                $from = $flock === null ? (($data['shared_from'] ?? null) ?: self::since($business, (string) $data['done_on'])) : null;
            }

            $trade = Trades::write($business, $flock, [
                'form_key' => $data['form_key'], 'kind' => LivestockTrade::SALE, 'done_on' => $data['done_on'], 'shared_from' => $from,
                'what' => ['eggs' => 'eggs', 'birds' => LivestockTradeLine::HEADS, 'litter' => 'dung'][$what] ?? 'other', 'lines' => [self::line($data, $amount)],
            ] + array_intersect_key($data, array_flip(['party_id', 'party_name', 'pay', 'paid_paisa', 'payment_account_id', 'commission_paisa', 'transport_paisa', 'wait_ok', 'wait_reason', 'note'])), $userId);

            (new PoultrySale)->forceFill([
                'business_id' => $business->getKey(), 'livestock_trade_id' => $trade->getKey(), 'what' => $what,
                'count' => $what === 'birds' ? null : $data['count'], 'count_unit' => $what === 'birds' ? null : $data['count_unit'], 'loose' => $what === 'eggs' ? (((int) ($data['loose'] ?? 0)) ?: null) : null,
                'rate_paisa' => (int) $data['rate_paisa'], 'price_by' => $data['price_by'], 'cut_kg' => $what === 'birds' ? (($data['cut_kg'] ?? null) ?: null) : null, 'cut_paisa' => (int) ($data['cut_paisa'] ?? 0), 'cut_note' => ($data['cut_note'] ?? null) ?: null,
                'shared_from' => $from,
            ])->save();

            return $trade;
        });
    }

    /** All pieces of a count of eggs: 12 trays and 7 = 367. @param array<string, mixed> $data */
    public static function pieces(array $data): int
    {
        $size = (int) (EggSettings::get('units')[$data['count_unit'] ?? 'piece'] ?? 1);

        return intdiv(Num::parse((string) (($data['count'] ?? null) ?: '0'), Num::QTY) * $size, 1000) + (int) ($data['loose'] ?? 0);
    }

    /**
     * What the buyer has to give, in paisa: the rate for what is paid for, less what was taken off in money.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws PoultryException count, kg, rate, cut
     */
    public static function amount(array $data): int
    {
        $rate = (int) $data['rate_paisa'];
        $by = (string) $data['price_by'];
        $qty = fn (mixed $v) => Num::parse((string) ($v ?: '0'), Num::QTY);

        if ($rate <= 0) {
            throw new PoultryException('poultry_sales.errors.rate', [], 'rate');
        }

        if ($data['what'] === 'eggs') {
            $pieces = self::pieces($data);

            if ($pieces < 1) {
                throw new PoultryException('poultry_sales.errors.count', [], 'count');
            }

            $sum = $by === 'all' ? $rate : Num::mulDiv($pieces, $rate, (int) (EggSettings::get('units')[$by] ?? 1));
        } elseif ($data['what'] === 'birds') {
            $kg = $qty($data['kg'] ?? null) - $qty($data['cut_kg'] ?? null);

            if ($by === 'kg' && $kg <= 0) {
                throw new PoultryException(blank($data['kg'] ?? null) ? 'poultry_sales.errors.kg' : 'poultry_sales.errors.cut_kg', [], blank($data['kg'] ?? null) ? 'kg' : 'cut_kg');
            }

            $sum = match ($by) {
                'kg' => Num::mulDiv($kg, $rate, 1000), 'piece' => (int) $data['heads'] * $rate, default => $rate
            };
        } else {
            if ($qty($data['count'] ?? null) <= 0) {
                throw new PoultryException('poultry_sales.errors.count', [], 'count');
            }

            $sum = $by === 'all' ? $rate : Num::mulDiv($qty($data['count']), $rate, 1000);
        }

        $left = $sum - (int) ($data['cut_paisa'] ?? 0);

        return $left > 0 ? $left : throw new PoultryException('poultry_sales.errors.cut', ['total' => Money::show($sum)], 'cut');
    }

    /** From which day on eggs sold on this day were picked up: after the last sale of eggs, as far back as there are any. */
    public static function since(Business $business, string $day): string
    {
        $least = CarbonImmutable::parse($day)->subDays((int) EggSettings::get('shared_days'))->toDateString();
        $last = LivestockTrade::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->standing()->where('kind', LivestockTrade::SALE)->where('done_on', '<=', $day)
            ->whereHas('lines', fn ($q) => $q->where('what', 'eggs'))->max('done_on');
        $from = $last === null ? $least : max($least, min($day, CarbonImmutable::parse($last)->addDay()->toDateString()));
        $picked = DB::table('livestock_records')->where('business_id', $business->getKey())->whereNull('cancelled_at')->where('kind', 'eggs')->where('qty', '>', 0)->whereBetween('done_on', [$from, $day])->exists();

        return $picked ? $from : $least;
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data */
    private static function enough(Business $business, int $pieces, array $data): void
    {
        $left = EggStore::hand($business)['left'];

        if ($pieces > $left && empty($data['more_ok'])) {
            throw new PoultryException('poultry_sales.errors.hand', ['n' => Display::number(max(0, $left))], 'more_ok');
        }
    }

    /** @param array<string, mixed> $data @return array<string, mixed> one line as Trades takes it */
    private static function line(array $data, int $amount): array
    {
        return ['amount_paisa' => $amount] + match ($data['what']) {
            'eggs' => ['qty' => (string) self::pieces($data)],
            'birds' => ['heads' => (int) $data['heads'], 'qty' => ($data['kg'] ?? null) ?: null],
            'litter' => ['qty' => (string) $data['count'], 'unit' => $data['count_unit'], 'name' => (string) __('poultry_sales.whats.litter', [], 'bn')],
            'bags' => ['qty' => (string) $data['count'], 'unit' => 'piece', 'name' => (string) __('poultry_sales.whats.bags', [], 'bn')],
            default => ['qty' => (string) $data['count'], 'unit' => $data['count_unit'], 'name' => (string) $data['name']],
        };
    }
}
