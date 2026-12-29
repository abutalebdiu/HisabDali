<?php

namespace App\Modules\FurnitureGoods\Support;

use App\Models\Business;
use App\Modules\FurnitureGoods\Models\FurnitureGood;
use App\Modules\FurnitureGoods\Models\FurnitureTally;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M71.02 "কাঠ মাপা": the only writer of furniture_tallies. A paper moves nothing in the stock: its total is typed into the purchase. Added by hand (batch 42). */
final class Tallies
{
    /** @return Builder<FurnitureTally> */
    public static function query(Business $b): Builder
    {
        return FurnitureTally::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
    }

    public static function find(Business $b, string $id): FurnitureTally
    {
        return self::query($b)->with(['item.baseUnit', 'party'])->whereKey(Str::isUuid($id) ? $id : null)->firstOrFail();
    }

    /** @return list<string> kinds of goods a paper of this kind can be for */
    public static function goodKinds(string $kind): array
    {
        return [$kind === FurnitureTally::LOG ? FurnitureGood::LOG : FurnitureGood::WOOD];
    }

    /**
     * Typed rows with their cubic feet. The number of the row stays, so that a
     * message stands at its own row; empty rows are left out.
     *
     * @param  array<int|string, mixed>  $rows
     * @return array{rows: array<int|string, array<string, mixed>>, pieces: int, cft: int}
     *
     * @throws FurnitureException no_measures, measure, pieces, too_small
     */
    public static function reckon(string $kind, array $rows): array
    {
        $out = [];

        foreach ($rows as $i => $row) {
            WoodMeasure::filled($row) && $out[$i] = WoodMeasure::row($row, $kind === FurnitureTally::LOG, 'rows.'.$i);
        }

        $out === [] && throw new FurnitureException('no_measures', [], 'rows');

        return ['rows' => $out, 'pieces' => array_sum(array_column($out, 'pieces')), 'cft' => array_sum(array_column($out, 'cft'))];
    }

    /**
     * @param  array<string, mixed>  $data  form_key, kind, day, party_id or from_words, item_id, rows, note
     *
     * @throws FurnitureException those of reckon(); item, party, day_ahead
     */
    public static function save(Business $b, array $data, ?string $userId): FurnitureTally
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $again = self::query($b)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            (string) $data['day'] > FurnitureSettings::today() && throw new FurnitureException('day_ahead', [], 'day');
            $sum = self::reckon((string) $data['kind'], (array) $data['rows']);
            $good = blank($data['item_id'] ?? null) ? null : FurnitureBook::find($b, $data['item_id']);
            filled($data['item_id'] ?? null) && ($good === null || ! in_array($good->kind, self::goodKinds((string) $data['kind']), true)) && throw new FurnitureException('tally_item', [], 'item_id');
            $party = blank($data['party_id'] ?? null) ? null : Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE)->find($data['party_id']);
            filled($data['party_id'] ?? null) && $party === null && throw new FurnitureException('party', [], 'party_id');

            $text = fn (string $k, int $max) => blank($data[$k] ?? null) ? null : mb_substr(trim((string) $data[$k]), 0, $max);
            $row = new FurnitureTally;
            $row->forceFill([
                'business_id' => $b->getKey(), 'kind' => $data['kind'], 'day' => $data['day'], 'party_id' => $party?->getKey(), 'from_words' => $party === null ? $text('from_words', 120) : null, 'item_id' => $good?->item_id,
                'rows' => array_values($sum['rows']), 'pieces' => $sum['pieces'], 'total_cft' => Num::format($sum['cft'], Num::QTY), 'note' => $text('note', 200), 'form_key' => $data['form_key'], 'created_by' => $userId,
            ])->save();
            Audit::record('commerce.furniture.tally.created', $row, summary: (string) __('furniture_goods.audit.tally', ['cft' => Num::format($sum['cft'], Num::QTY)], 'bn'), business: $b);

            return $row;
        });
    }

    /** Written wrongly: the paper goes; nothing hangs on it. */
    public static function remove(FurnitureTally $row): void
    {
        $row->delete();
        Audit::record('commerce.furniture.tally.removed', $row, summary: (string) __('furniture_goods.audit.tally_gone', ['day' => $row->day->toDateString()], 'bn'), business: (string) $row->business_id);
    }

    /** The owner deletes the account: words of who sold the wood go. */
    public static function forget(string $userId): void
    {
        DB::table('furniture_tallies')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->update(['from_words' => null, 'note' => null, 'updated_at' => now()]);
    }
}
