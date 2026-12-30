<?php

namespace App\Modules\DataRetention\Support;

use App\Modules\DataRetention\Models\DataClass;
use App\Modules\DataRetention\Models\RetentionHold;
use App\Modules\DataRetention\Models\RetentionRun;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M26.06 What the page of the plan shows, and how many rows a shorter period means. Reads only. Added by hand (batch 49). */
final class RetentionPlan
{
    /** @return array{classes: list<array<string, mixed>>, last: ?RetentionRun, real: ?RetentionRun, holds: int, late: int, due: int, unsure: int} */
    public static function page(): array
    {
        $last = RetentionRun::last();
        $found = $last === null ? collect() : $last->lines()->get()->keyBy(fn ($l) => $l->class_key.'|'.$l->table_name);
        $inForce = Periods::all();
        $classes = [];
        $unsure = 0;

        foreach (Keepers::plan() as ['class' => $class, 'lines' => $lines, 'rest' => $rest, 'whole' => $whole]) {
            $months = $inForce[$class->key] ?? null;
            $rows = [];

            foreach ($lines as $keeper) {
                $unsure += $keeper->kind === 'unknown' ? 1 : 0;
                $rows[] = ['keeper' => $keeper, 'found' => $found->get($class->key.'|'.$keeper->table), 'keeps' => self::keeps($keeper, $months, $class->end_action)];
            }

            $classes[] = ['class' => $class, 'rows' => $rows, 'rest' => $rest, 'whole' => $whole, 'months' => $months, 'waits' => Periods::waits($class, $months)];
        }

        return ['classes' => $classes, 'last' => $last, 'real' => RetentionRun::lastReal(), 'holds' => RetentionHold::query()->whereNull('released_at')->count(), 'late' => Holds::late(), 'due' => (int) $last?->due, 'unsure' => $unsure];
    }

    /** How long the rows of a table are kept, in words; null where a day plays no part. @return null|array{text: string, shorter: ?string} shorter: the module's own longer period that the class cuts */
    private static function keeps(Keeper $keeper, ?int $months, string $end): ?array
    {
        if (! in_array($keeper->kind, ['night', 'job'], true)) {
            return null;
        }

        if ($keeper->stays($end)) {
            return ['text' => (string) __('retention_plan.keeps.'.($end === 'keep_for_law' ? 'law' : 'no_period')), 'shorter' => null];
        }

        $own = $keeper->ownPeriod();
        $class = $months === null ? null : self::span('months', $months);

        if ($own === null) {
            return $class === null || $keeper->day === null ? ['text' => (string) __('retention_plan.keeps.'.($keeper->kind === 'job' ? 'own_rule' : 'no_period')), 'shorter' => null] : ['text' => $class, 'shorter' => null];
        }

        $mine = self::span($own[0], $own[1]);
        $cutByClass = $months !== null && Periods::cut($months)->gt($own[0] === 'days' ? now()->subDays($own[1]) : now()->subMonthsNoOverflow($own[1]));

        return $cutByClass ? ['text' => (string) $class, 'shorter' => $mine] : ['text' => $mine, 'shorter' => null];
    }

    private static function span(string $unit, int $n): string
    {
        return (string) __('retention_plan.keeps.'.$unit, ['n' => Display::number($n)]);
    }

    /** Is the new period shorter than the one the class has now? */
    public static function isShorter(DataClass $class, ?int $months, string $end): bool
    {
        $long = fn (?int $m, ?string $e) => $m === null || $e === 'keep_for_law' ? PHP_INT_MAX : $m;

        return $long($months, $end) < $long($class->retention_months, $class->end_action);
    }

    /**
     * Rows that would go because of a shorter period and would stay with the one of now. Null: could not be counted.
     *
     * @param list<string> $tables as they will stand in the class
     */
    public static function more(DataClass $class, int $months, array $tables): ?int
    {
        $sum = 0;

        try {
            foreach (array_intersect($tables, DB::table('information_schema.tables')->whereRaw('table_schema = current_schema()')->pluck('table_name')->all()) as $table) {
                $keeper = Keepers::of($class->key, $table);
                $new = $keeper->cut($months, false, now());
                $old = $keeper->cut($class->retention_months, $keeper->stays($class->end_action), now());

                if ($new === null || ($old !== null && ! $new->gt($old))) {
                    continue;
                }

                $sum += DB::transaction(function () use ($keeper, $new, $old) {
                    DB::statement("select set_config('statement_timeout', '20s', true)");

                    return $keeper->due($new)->count() - ($old === null ? 0 : $keeper->due($old)->count());
                });
            }
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return $sum;
    }
}
