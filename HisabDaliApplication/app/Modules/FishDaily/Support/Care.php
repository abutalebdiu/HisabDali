<?php

namespace App\Modules\FishDaily\Support;

use App\Models\Business;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use Illuminate\Support\Collection;

/**
 * M85.03 Medicine, lime, fertiliser and other work on the water, for one pond
 * or several with the amount shared. Medicine for ponds with fish is a record
 * of treatment; lime, fertiliser and whatever is given to a pond without fish
 * is work on the water. No dose is proposed. Written through Records alone.
 * Added by hand (batch 47).
 */
final class Care
{
    public const WHAT = ['medicine', 'lime', 'fertilizer', 'change', 'other'];

    /**
     * $data: form_key, done_on, what, ponds (ids), how (size|alike), qty,
     * unit, source (none|stock|bought), item_id, stock_location_id, name,
     * cost_paisa, pay, payment_account_id, party_id, seen (why), by_whom,
     * wait_days (until the fish may be sold), of_cycle (Ponds::target).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FishDailyException ponds, no_size, and those of Records
     */
    public static function write(Business $business, array $data, string $userId): void
    {
        $ponds = Ponds::pick($business, (array) $data['ponds']);
        $medicine = $data['what'] === 'medicine';
        $fish = Ponds::targets($ponds, (string) $data['done_on'], ($data['of_cycle'] ?? null) ?: null, ($data['source'] ?? null) === 'stock')->every(fn (object $t) => $t->of instanceof LivestockBatch);
        $days = (int) ($data['wait_days'] ?? 0);

        Ponds::write($ponds, $medicine && $fish ? 'treatment' : 'water', array_diff_key($data, array_flip(['ponds', 'how', 'what', 'wait_days'])) + ['work' => $data['what'], 'wait' => $days > 0 ? ['fish' => $days] : []], (string) ($data['how'] ?? 'alike'), $userId);
    }

    /** What a record is, in the words of this page. */
    public static function what(object $record): string
    {
        $details = is_string($record->details) ? json_decode($record->details, true) : $record->details;

        return $record->kind === 'treatment' ? 'medicine' : (in_array($work = data_get($details, 'work'), self::WHAT, true) ? $work : 'other');
    }

    /**
     * What was given between two days, the newest first; one entry for what was given to several ponds at once.
     *
     * @return Collection<int, object{record: LivestockRecord, what: string, ponds: list<string>, qty: ?float, cost: int}>
     */
    public static function list(Business $business, string $from, string $to, ?string $unitId = null): Collection
    {
        return LivestockRecord::query()->withoutGlobalScope('business')->where('livestock_records.business_id', $business->getKey())->standing()->whereIn('livestock_unit_id', Ponds::all($business)->keys())->whereIn('kind', ['treatment', 'water'])->whereBetween('done_on', [$from, $to])
            ->with(['unitRow.asset', 'creator:id,name'])->orderByDesc('done_on')->orderByDesc('created_at')->orderBy('line_no')->limit((int) FishDailySettings::get('list_max'))->get()->groupBy('form_key')
            ->filter(fn (Collection $g) => $unitId === null || $g->contains('livestock_unit_id', $unitId))
            ->map(fn (Collection $g) => (object) ['record' => $g[0], 'what' => self::what($g[0]), 'ponds' => $g->map(fn (LivestockRecord $r) => (string) $r->unitRow->asset->name)->all(), 'qty' => $g->whereNotNull('qty')->isEmpty() ? null : (float) $g->sum('qty'), 'cost' => (int) $g->sum('cost_paisa')])->values();
    }
}
