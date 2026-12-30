<?php

namespace App\Modules\FatWeights\Support;

use App\Models\Business;
use App\Modules\FatCattle\Support\FatException;
use App\Modules\FatCattle\Support\FatSettings;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Records;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M59.03 Writing one weighing of many animals: a record "weight" of the
 * engine for each (Records), with how it was found. Only what was changed on
 * the page is touched; a figure that stands is cancelled and written anew,
 * and a page that was open while somebody else wrote the same animal is
 * refused for it. The business first, then the animals by id.
 * Added by hand (batch 36).
 */
final class Weighings
{
    /**
     * @param  array<string, array{kg: ?float, how: ?string, girth: ?float, length: ?float}>  $rows  by unit id, as Tape::read(); kg null: not weighed
     * @param  array<string, ?float>  $was  what the page showed
     * @param  bool  $all  may change what others wrote (agri.livestock.record.cancel)
     * @return int animals whose figure was changed
     *
     * @throws FatException day_later, day_old, changed, not_yours; and those of Livestock
     */
    public static function write(Business $b, string $day, array $rows, array $was, ?string $userId, bool $all = true): int
    {
        self::checkDay($day);

        return DB::transaction(function () use ($b, $day, $rows, $was, $userId, $all) {
            $changed = array_filter($rows, fn (array $r, string $id) => ! self::same($r['kg'], $was[$id] ?? null), ARRAY_FILTER_USE_BOTH);

            if ($changed === []) {
                return 0;
            }

            DB::table('businesses')->where('id', $b->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->value('id');
            $units = LivestockUnit::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form', LivestockUnit::ANIMAL)->whereIn('id', array_keys($changed))->orderBy('id')->lockForUpdate()->get()->load('asset');
            $stand = LivestockRecord::query()->withoutGlobalScope('business')->standing()->whereIn('livestock_unit_id', $units->modelKeys())->whereNull('livestock_batch_id')->where('kind', 'weight')->where('done_on', $day)->orderBy('created_at')->get()->groupBy('livestock_unit_id');
            $now = fn (LivestockUnit $u) => ($r = ($stand[$u->getKey()] ?? collect())->last()) === null ? null : (float) $r->qty;
            $others = $units->filter(fn (LivestockUnit $u) => ! self::same($now($u), $was[$u->getKey()] ?? null) && ! self::same($now($u), $changed[$u->getKey()]['kg']));

            if ($others->isNotEmpty()) {
                throw new FatException('changed', ['names' => $others->map(fn (LivestockUnit $u) => $u->asset->name)->implode(', ')], 'rows');
            }

            $n = 0;

            foreach ($units as $u) {
                $new = $changed[(string) $u->getKey()];

                if (self::same($now($u), $new['kg'])) {
                    continue;
                }

                foreach ($stand[$u->getKey()] ?? [] as $r) {
                    if (! $all && (string) $r->created_by !== (string) $userId) {
                        throw new FatException('not_yours', ['name' => $u->asset->name], 'rows');
                    }

                    Records::cancel($r, (string) __('fat_weights.corrected', [], 'bn'), $userId);
                }

                $new['kg'] === null || Records::write($u, null, 'weight', ['form_key' => (string) Str::uuid(), 'done_on' => $day, 'qty' => (string) $new['kg'], 'how' => $new['how'], 'girth' => $new['girth'], 'length' => $new['length']], $userId);
                $n++;
            }

            return $n;
        });
    }

    /** @throws FatException day_later, day_old */
    public static function checkDay(string $day): void
    {
        if ($day > LivestockSettings::today()) {
            throw new FatException('day_later', [], 'day');
        }
        if ($day < self::firstDay()) {
            throw new FatException('day_old', ['n' => Display::number((int) FatSettings::get('back_days'))], 'day');
        }
    }

    public static function firstDay(): string
    {
        return CarbonImmutable::parse(LivestockSettings::today())->subDays((int) FatSettings::get('back_days'))->toDateString();
    }

    private static function same(?float $a, ?float $b): bool
    {
        return $a === null || $b === null ? $a === $b : abs($a - $b) < 0.0055;
    }
}
