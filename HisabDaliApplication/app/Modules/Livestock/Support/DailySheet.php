<?php

namespace App\Modules\Livestock\Support;

use App\Models\Business;
use Illuminate\Support\Facades\DB;

/** M30.02 The sheet of one day: feed, milk, eggs and deaths of all animals, batches and cycles in one save. All of it is written or nothing. Added by hand (batch 25). */
final class DailySheet
{
    /**
     * $rows: key of Units::holders() => [item_id, feed (how much), morning,
     * evening, good, broken, dead, note]. With an item the feed comes out of
     * the store; without one only the amount (kg) is written.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @return int how many records there are now of this form
     *
     * @throws LivestockException sheet (with the name of the animal), and those of Vouchers and Stock
     */
    public static function save(Business $business, string $formKey, string $day, ?string $storeId, array $rows, ?string $userId): int
    {
        return DB::transaction(function () use ($business, $formKey, $day, $storeId, $rows, $userId) {
            // The same sheet sent twice waits here and then finds its records.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['livestock.sheet:'.$formKey]);
            $made = DB::table('livestock_records')->where('business_id', $business->getKey())->where('form_key', $formKey)->count();

            if ($made > 0) {
                return $made;
            }

            $items = DB::table('items')->where('business_id', $business->getKey())->whereIn('id', array_filter(array_column($rows, 'item_id')))->pluck('name', 'id');
            $work = [];

            foreach ($rows as $key => $r) {
                [$unit, $batch] = Units::resolve($business, (string) $key) ?? throw new LivestockException('unit', [], 'rows');
                $work[] = [$unit, $batch, $r];
            }

            // Always in the same order, so that two sheets do not wait for each other.
            usort($work, fn (array $a, array $b) => strcmp((string) $a[0]->getKey(), (string) $b[0]->getKey()));
            $line = 0;

            foreach ($work as [$unit, $batch, $r]) {
                try {
                    foreach (self::records($r, $storeId, $items->all()) as $kind => $data) {
                        Records::write($unit, $batch, $kind, $data + ['form_key' => $formKey, 'line_no' => $line, 'done_on' => $day], $userId);
                        $line++;
                    }
                } catch (LivestockException $e) {
                    $who = $batch !== null ? $unit->asset->name.': '.$batch->operation->title : $unit->label();
                    throw new LivestockException('sheet', ['who' => $who, 'why' => $e->userMessage()], 'rows.'.Units::key($unit, $batch));
                }
            }

            return $line;
        });
    }

    /** @param array<string, mixed> $r @param array<string, string> $items @return array<string, array<string, mixed>> kind => data */
    private static function records(array $r, ?string $storeId, array $items): array
    {
        $out = [];
        $some = fn (string ...$keys) => array_filter($keys, fn (string $k) => (float) ($r[$k] ?? 0) > 0) !== [];

        if ($some('feed')) {
            $item = ($r['item_id'] ?? null) ?: null;
            $out['feed'] = ['qty' => (string) $r['feed'], 'unit' => $r['unit'] ?? 'kg', 'source' => $item !== null ? 'stock' : 'none', 'item_id' => $item, 'stock_location_id' => $storeId, 'name' => $item !== null ? ($items[$item] ?? null) : null];
        }
        if ($some('morning', 'evening')) {
            $out['milk'] = ['morning' => $r['morning'] ?? 0, 'evening' => $r['evening'] ?? 0];
        }
        if ($some('good', 'broken')) {
            $out['eggs'] = ['qty' => (int) ($r['good'] ?? 0), 'broken' => (int) ($r['broken'] ?? 0)];
        }
        if (filled($r['note'] ?? null)) {
            $out['note'] = ['note' => $r['note']];
        }
        if ($some('dead')) {
            // Last: an animal that died that day still ate and gave milk before.
            $out['death'] = ['heads' => (int) $r['dead']];
        }

        return $out;
    }
}
