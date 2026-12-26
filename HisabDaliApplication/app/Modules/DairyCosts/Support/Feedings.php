<?php

namespace App\Modules\DairyCosts\Support;

use App\Models\Business;
use App\Modules\DairyCosts\Models\DairyFeeding;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\Livestock\Support\Records;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M58.04 Feeding the cows of a farm: one form for all of them, those in milk
 * or chosen ones, shared alike or by a share he gives. A fattening farm
 * (batch 36, FatCosts\Support\FatFeedings) feeds a lot or by weight too. The only writer of
 * dairy_feedings; what each cow got, stock and money are Records::writeMany().
 * Added by hand (batch 35).
 */
final class Feedings
{
    /**
     * $data as Records::writeMany() (form_key, done_on, name, qty, unit,
     * source, item_id, stock_location_id, cost_paisa, pay, payment_account_id,
     * party_id), and who (all|milking|chosen|lot), units (ids, when chosen or a
     * lot), shares (unit id => share in thousandths, or empty: alike); of a
     * fattening farm also fat_lot_id and by_weight (the shares are weights).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws LivestockException and those of Vouchers, Stock and Lots
     */
    public static function write(Business $b, array $data, ?string $userId): DairyFeeding
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['dairy_feeding:'.$data['form_key']]);
            $again = DairyFeeding::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                // Taken back since: the old form does not bring it back without a word.
                return $again->records()->exists() ? $again : throw new LivestockException('cancelled', [], 'done_on');
            }

            $shares = array_filter((array) ($data['shares'] ?? []), fn ($s) => (int) $s > 0);
            $chosen = in_array($data['who'], ['chosen', DairyFeeding::LOT], true);
            $ids = $chosen ? array_values(array_unique(array_map('strval', (array) ($data['units'] ?? [])))) : [];
            $units = self::units($b, $data['who'], $ids, (string) $data['done_on']);
            $shares = array_intersect_key($shares, $units->keyBy(fn (LivestockUnit $u) => (string) $u->getKey())->all());

            if ($units->isEmpty()) {
                throw new LivestockException('unit', [], 'units');
            }

            $bought = $data['source'] === 'bought';
            $row = new DairyFeeding;
            $row->forceFill([
                'business_id' => $b->getKey(), 'done_on' => $data['done_on'], 'name' => $data['name'], 'source' => $data['source'], 'qty' => ($data['qty'] ?? null) ?: null, 'unit' => $data['source'] === 'stock' ? null : (($data['unit'] ?? null) ?: null),
                'item_id' => $data['item_id'] ?? null, 'stock_location_id' => $data['stock_location_id'] ?? null, 'paid_paisa' => $bought ? (int) $data['cost_paisa'] : null, 'pay' => $bought ? $data['pay'] : null, 'payment_account_id' => $data['payment_account_id'] ?? null, 'party_id' => $data['party_id'] ?? null,
                'who' => $data['who'], 'alike' => $shares === [], 'shares' => $shares !== [] ? $shares : ($chosen ? array_fill_keys($ids, 1) : null), 'form_key' => $data['form_key'], 'created_by' => $userId,
                'fat_lot_id' => $data['who'] === DairyFeeding::LOT ? $data['fat_lot_id'] : null, 'by_weight' => (bool) ($data['by_weight'] ?? false),
            ])->save();
            $records = Records::writeMany($units, 'feed', $data, $shares === [] ? null : $shares, $userId);
            // Out of the store the unit is the item's.
            $data['source'] === 'stock' && $row->forceFill(['unit' => $records->first()->unit === null ? null : mb_substr((string) $records->first()->unit, 0, 10)])->save();

            return $row;
        });
    }

    /** The same again on another day, for the cows that are there then. */
    public static function repeat(Business $b, DairyFeeding $first, string $day, string $formKey, ?string $userId): DairyFeeding
    {
        return self::write($b, [
            'form_key' => $formKey, 'done_on' => $day, 'name' => $first->name, 'source' => $first->source, 'qty' => $first->qty === null ? null : (string) $first->qty, 'unit' => $first->unit, 'item_id' => $first->item_id, 'stock_location_id' => $first->stock_location_id,
            'cost_paisa' => $first->paid_paisa, 'pay' => $first->pay, 'payment_account_id' => $first->payment_account_id, 'party_id' => $first->party_id, 'who' => $first->who, 'units' => array_keys((array) $first->shares), 'shares' => $first->alike ? [] : (array) $first->shares,
        ], $userId);
    }

    /** The whole feeding goes back, with stock and money. @throws LivestockException cancelled */
    public static function undo(DairyFeeding $feeding, string $reason, ?string $userId): void
    {
        $record = $feeding->records()->first();

        if ($record === null) {
            throw new LivestockException('cancelled', [], 'reason');
        }

        Records::cancel($record, $reason, $userId);
    }

    /** Feedings that stand, of these days, in the order they were written; n and cost_paisa of the records. @return Collection<int, DairyFeeding> */
    public static function between(Business $b, string $from, string $to): Collection
    {
        return DairyFeeding::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereBetween('done_on', [$from, $to])->whereHas('records')->withCount('records')->withSum('records', 'cost_paisa')->orderBy('done_on')->orderBy('created_at')->get();
    }

    /** Feed that was written for one animal on another page. @return Collection<int, LivestockRecord> */
    public static function alone(Business $b, string $day): Collection
    {
        return LivestockRecord::query()->withoutGlobalScope('business')->standing()->where('livestock_records.business_id', $b->getKey())->where('kind', 'feed')->where('done_on', $day)->whereNull('livestock_batch_id')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('dairy_feedings as f')->whereColumn('f.form_key', 'livestock_records.form_key')->whereColumn('f.business_id', 'livestock_records.business_id'))->with('unitRow.asset')->orderBy('created_at')->get();
    }

    /** Names he used lately, for the taps of the form. @return list<string> */
    public static function names(Business $b): array
    {
        $most = (int) DairyCostSettings::get('names_max');
        $own = DB::table('dairy_feedings')->where('business_id', $b->getKey())->where('done_on', '>=', CarbonImmutable::parse(DairyCostSettings::today())->subDays(60)->toDateString())->groupBy('name')->orderByRaw('count(*) desc, name')->limit($most)->pluck('name')->all();

        return array_slice(array_values(array_unique([...$own, ...(array) __('dairy_costs.feeds')])), 0, $most);
    }

    /** @param list<string> $ids @return Collection<int, LivestockUnit> */
    private static function units(Business $b, string $who, array $ids, string $day): Collection
    {
        if ($who === 'chosen' || $who === DairyFeeding::LOT) {
            $all = Cows::all($b)->keyBy(fn (LivestockUnit $u) => (string) $u->getKey());

            // Of a feeding that is written again, those who have left are simply not there.
            return collect($ids)->filter(fn (string $id) => Str::isUuid($id) && isset($all[$id]))->map(fn (string $id) => $all[$id])->values();
        }

        return ($who === 'milking' ? Cows::milking($b) : Cows::all($b))->filter(fn (LivestockUnit $u) => $u->got_on === null || $u->got_on->toDateString() <= $day)->values();
    }
}
