<?php

namespace App\Modules\DairyMilk\Support;

use App\Models\Business;
use App\Modules\DairyCows\Support\DairyException;
use App\Modules\DairyCows\Support\DairySettings;
use App\Modules\DairyMilk\Models\DairyMilkDay;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Records;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M58.02 Writing the milk of one time of a day for many cows at once. Only
 * what was changed on the page is touched: a figure that stands is cancelled
 * and written anew, so nothing is ever added up twice. A page that was open
 * while somebody else wrote the same cow is refused for that cow and shows
 * the new figure. The animals are held first (by id), then the day. The only
 * writer of dairy_milk_days. Added by hand (batch 35).
 */
final class Milkings
{
    public const WENT = ['calf', 'home', 'spoiled'];

    /**
     * @param  array<string, ?float>  $litres  by unit id; null: not written
     * @param  array<string, ?float>  $was  what the page showed
     * @param  array{calf?: float, home?: float, spoiled?: float, note?: ?string}  $went
     * @param  array{calf?: float, home?: float, spoiled?: float}  $wentWas
     * @param  bool  $all  may change what others wrote (agri.livestock.record.cancel)
     * @return int cows whose figure was changed
     *
     * @throws DairyException day_old, day_later, changed, not_yours; and those of Livestock
     */
    public static function write(Business $b, string $day, string $time, array $litres, array $was, array $went, array $wentWas, ?string $userId, bool $all = true): int
    {
        in_array($time, MilkFigures::TIMES, true) || throw new \InvalidArgumentException("No such time: {$time}");
        self::checkDay($day);

        return DB::transaction(function () use ($b, $day, $time, $litres, $was, $went, $wentWas, $userId, $all) {
            // Only the cows whose field was touched.
            $changed = array_filter($litres, fn (?float $v, string $id) => ! self::same($v, $was[$id] ?? null), ARRAY_FILTER_USE_BOTH);
            // The business before the animals, as Heads::lock().
            DB::table('businesses')->where('id', $b->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->value('id');
            $units = $changed === [] ? collect() : LivestockUnit::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', array_keys($changed))->orderBy('id')->lockForUpdate()->get()->load('asset');
            $now = MilkFigures::days($b, $units->map(fn ($u) => (string) $u->getKey())->all(), $day, $day);
            $others = [];
            $n = 0;

            foreach ($units as $u) {
                $id = (string) $u->getKey();
                $stands = $now[$id][$day][$time] ?? null;

                if (! self::same($stands, $was[$id] ?? null) && ! self::same($stands, $changed[$id])) {
                    $others[$id] = $u->asset->name;
                }
            }

            if ($others !== []) {
                throw new DairyException('changed', ['names' => implode(', ', $others)], 'milk');
            }

            foreach ($units as $u) {
                $id = (string) $u->getKey();

                if (! self::same($now[$id][$day][$time] ?? null, $changed[$id])) {
                    self::set($u, $day, $time, $changed[$id], $userId, $all);
                    $n++;
                }
            }

            self::went($b, $day, $went, $wentWas, $userId);

            return $n;
        });
    }

    /** @throws DairyException day_later, day_old */
    public static function checkDay(string $day): void
    {
        if ($day > LivestockSettings::today()) {
            throw new DairyException('day_later', [], 'day');
        }
        if ($day < self::firstDay()) {
            throw new DairyException('day_old', ['n' => \App\Support\Display::number((int) DairySettings::get('back_days'))], 'day');
        }
    }

    /** The oldest day whose milk may still be written. */
    public static function firstDay(): string
    {
        return CarbonImmutable::parse(LivestockSettings::today())->subDays((int) DairySettings::get('back_days'))->toDateString();
    }

    // ------------------------------------------------------------------ steps

    /** One figure of one cow in place of what stands. */
    private static function set(LivestockUnit $unit, string $day, string $time, ?float $litre, ?string $userId, bool $all): void
    {
        $other = $time === 'morning' ? 'evening' : 'morning';
        $keep = 0.0;

        foreach (LivestockRecord::query()->withoutGlobalScope('business')->standing()->where('livestock_unit_id', $unit->getKey())->whereNull('livestock_batch_id')->where('kind', 'milk')->where('done_on', $day)->get() as $r) {
            $at = $r->detail('at');

            if ($at === $other || ($at === null && (float) $r->detail($time, 0) <= 0)) {
                continue;
            }

            if (! $all && (string) $r->created_by !== (string) $userId) {
                throw new DairyException('not_yours', ['name' => $unit->asset->name, 'n' => \App\Support\Display::quantity($at === null ? (float) $r->detail($time, 0) : (float) $r->qty)], 'milk');
            }

            // A row of the older form may hold the other time too: that one stays.
            $at === null && $keep += (float) $r->detail($other, 0);
            Records::cancel($r, (string) __('dairy_milk.corrected', [], 'bn'), $userId);
        }

        foreach (array_filter([$time => $litre, $other => $keep > 0 ? $keep : null], fn ($v) => $v !== null) as $at => $v) {
            // A new key each time: the state under the lock says whether anything has to be written at all.
            Records::write($unit, null, 'milk', ['form_key' => (string) Str::uuid(), 'done_on' => $day, 'at' => $at, $at => $v], $userId);
        }
    }

    /** @param array<string, mixed> $went @param array<string, mixed> $was @throws DairyException changed_day */
    private static function went(Business $b, string $day, array $went, array $was, ?string $userId): void
    {
        $touched = array_filter(self::WENT, fn (string $k) => array_key_exists($k, $went) && ! self::same((float) $went[$k], (float) ($was[$k] ?? 0)));
        $note = array_key_exists('note', $went) ? (trim((string) $went['note']) ?: null) : false;

        if ($touched === [] && ($note === false || $note === ((trim((string) ($was['note'] ?? '')) ?: null)))) {
            return;
        }

        DB::table('dairy_milk_days')->insertOrIgnore(['id' => (string) Str::uuid7(), 'business_id' => $b->getKey(), 'day' => $day, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
        $row = DairyMilkDay::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('day', $day)->lockForUpdate()->firstOrFail();

        foreach ($touched as $k) {
            if (! self::same((float) $row->{$k}, (float) ($was[$k] ?? 0)) && ! self::same((float) $row->{$k}, (float) $went[$k])) {
                throw new DairyException('changed_day', [], $k);
            }

            $row->forceFill([$k => round((float) $went[$k], 2)]);
        }

        $note === false || $row->forceFill(['note' => $note === null ? null : mb_substr($note, 0, 200)]);
        $row->save();
    }

    private static function same(?float $a, ?float $b): bool
    {
        // The page has two digits after the point; a row of another page may have three.
        return $a === null || $b === null ? $a === $b : abs($a - $b) < 0.0055;
    }
}
