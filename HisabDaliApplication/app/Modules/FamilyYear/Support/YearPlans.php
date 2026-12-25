<?php

namespace App\Modules\FamilyYear\Support;

use App\Models\Business;
use App\Modules\Budgets\Support\Headings;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\FamilyBook;
use App\Modules\Family\Support\FamilyException;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\Family\Support\Members;
use App\Modules\FamilyYear\Models\FamilyYearPlan;
use App\Modules\HomeMoney\Support\BudgetWords;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M53.03 The only writer of family_year_plans. A year begins with any month;
 * two plans never share a month, so a cost counts in one of them. A line is a
 * heading of costs for all of the family or for one member, with the sum of
 * the whole year and, if one wants, the months it falls in. Headings are
 * those of the monthly budget (Budgets\Support\Headings); a heading stands
 * for what is under it, so the two may not both be in a plan for the same
 * person.
 *
 * The proposal for a new year is made from what was spent in the last twelve
 * full months, or from the plan before; nothing is saved until the person
 * looked at it and pressed.
 *
 * Added by hand (batch 33).
 */
final class YearPlans
{
    /** The headings families forget in a budget of a month: school, doctor, festivals. */
    public const FIRST = ['5190', '5170', '5250'];

    public static function query(Business $business): Builder
    {
        return FamilyYearPlan::query()->withoutGlobalScope('business')->where('family_year_plans.business_id', $business->getKey());
    }

    /** The plan that has this day in it. */
    public static function on(Business $business, string $day): ?FamilyYearPlan
    {
        $first = CarbonImmutable::parse($day)->startOfMonth();

        return self::query($business)->where('starts_on', '<=', $first->toDateString())->where('starts_on', '>', $first->subMonths(12)->toDateString())->first();
    }

    /** The one the page opens with: of today, else the next one, else the last one. */
    public static function current(Business $business): ?FamilyYearPlan
    {
        $today = Family::today();

        return self::on($business, $today) ?? self::query($business)->where('starts_on', '>', $today)->orderBy('starts_on')->first() ?? self::query($business)->orderByDesc('starts_on')->first();
    }

    /**
     * @param  array{starts_on: string, words: ?string, key?: ?string, lines: list<array{id?: ?string, account_id: string, member_id: ?string, paisa: int, months: list<int>, words: ?string, row?: int}>}  $data
     *
     * @throws FamilyException family_year.errors.*
     */
    public static function save(Business $business, ?FamilyYearPlan $plan, array $data, string $userId): FamilyYearPlan
    {
        return DB::transaction(function () use ($business, $plan, $data, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();

            if ($plan === null && filled($data['key'] ?? null) && ($sent = self::query($business)->where('form_key', $data['key'])->first()) !== null) {
                return $sent;
            }

            $new = $plan === null;
            $plan = $new ? new FamilyYearPlan : self::query($business)->whereKey($plan->getKey())->lockForUpdate()->firstOrFail();
            $first = CarbonImmutable::parse($data['starts_on'])->startOfMonth();

            if (self::query($business)->where('starts_on', '>', $first->subMonths(12)->toDateString())->where('starts_on', '<', $first->addMonths(12)->toDateString())->when(! $new, fn ($q) => $q->whereKeyNot($plan->getKey()))->exists()) {
                throw new FamilyException('family_year.errors.overlap', 'starts');
            }

            $lines = self::lines($business, $plan, $data['lines']);
            $plan->forceFill(['business_id' => $business->getKey(), 'starts_on' => $first->toDateString(), 'data' => json_encode(['words' => $data['words'] ?? null, 'lines' => $lines], JSON_UNESCAPED_UNICODE)]
                + ($new ? ['form_key' => $data['key'] ?? null, 'created_by' => $userId] : []))->save();

            Audit::record('home.family.year.'.($new ? 'made' : 'changed'), $plan, summary: __('family_year.audit.'.($new ? 'made' : 'changed'), ['year' => $plan->label('bn')], 'bn'), meta: ['lines' => count($lines)], business: $business);
            $new || YearAlerts::again($business, $plan);

            return $plan;
        });
    }

    public static function remove(Business $business, FamilyYearPlan $plan): void
    {
        DB::transaction(function () use ($business, $plan) {
            $plan = self::query($business)->whereKey($plan->getKey())->lockForUpdate()->firstOrFail();
            Audit::record('home.family.year.removed', $plan, summary: __('family_year.audit.removed', ['year' => $plan->label('bn')], 'bn'), business: $business);
            $plan->delete();
        });
    }

    // ------------------------------------------------------------- where a new plan starts from

    /**
     * What was spent in the last twelve full months, as rows for the form, rounded up. School, doctor and festivals come first, with an
     * empty box when nothing was spent on them. A heading that came in three months or fewer keeps those months, when the book is old
     * enough to tell.
     *
     * @return array{lines: list<array{account_id: string, member_id: ?string, paisa: ?int, months: list<int>, words: null}>, from: string, until: string, months: int} months = how many of the twelve have any cost
     */
    public static function fromCosts(Business $business, string $startsOn): array
    {
        $end = min(CarbonImmutable::parse($startsOn)->subDay()->toDateString(), CarbonImmutable::parse(Family::today())->startOfMonth()->subDay()->toDateString());
        $from = CarbonImmutable::parse($end)->startOfMonth()->subMonths(11)->toDateString();
        $headings = Headings::of((string) $business->getKey());
        $members = Members::options($business);
        $sums = $when = $seen = [];

        foreach (FamilyBook::table($business, FamilyRights::mine(), $from, $end) as $r) {
            $seen[$r['month']] = true;

            if ($headings->has($r['account_id'])) {
                // The costs of somebody who left the family are common ones in the new year.
                $key = $r['account_id'].'|'.(isset($members[$r['member_id'] ?? '']) ? $r['member_id'] : '');
                $sums[$key] = ($sums[$key] ?? 0) + $r['paisa'];
                $when[$key][(int) substr($r['month'], 5)] = true;
            }
        }

        arsort($sums);
        $lines = [];

        foreach (array_filter($sums, fn (int $p) => $p > 0) as $key => $paisa) {
            [$account, $member] = explode('|', $key);
            $months = array_keys($when[$key]);
            sort($months);
            $lines[] = ['account_id' => $account, 'member_id' => $member === '' ? null : $member, 'paisa' => BudgetWords::round($paisa), 'months' => count($seen) >= 10 && count($months) <= 3 ? $months : [], 'words' => null];
        }

        return ['lines' => self::usualFirst($headings, $lines), 'from' => $from, 'until' => $end, 'months' => count($seen)];
    }

    /** The lines of a plan again, for another year. @return list<array{account_id: string, member_id: ?string, paisa: int, months: list<int>, words: ?string}> */
    public static function fromPlan(Business $business, FamilyYearPlan $plan): array
    {
        $members = Members::options($business);
        $headings = Headings::of((string) $business->getKey());

        return array_values(array_map(fn (array $l) => array_diff_key($l, ['id' => 1]), array_filter($plan->lines(), fn (array $l) => $headings->has($l['account_id']) && ($l['member_id'] === null || isset($members[$l['member_id']])))));
    }

    /** Headings for the pickers: id => name. @param list<string> $keep those of the plan that is open @return array<string, string> */
    public static function headings(Business $business, array $keep = []): array
    {
        $headings = Headings::of((string) $business->getKey());
        $out = [];

        foreach ($headings->rows as $id => $row) {
            if ($row['offered'] || in_array($id, $keep, true)) {
                $out[$id] = $headings->name($id);
            }
        }

        uksort($out, fn (string $a, string $b) => [self::place($headings, $a), $headings->rows[$a]['code']] <=> [self::place($headings, $b), $headings->rows[$b]['code']]);

        return $out;
    }

    /** M01.05: the plans in the families of this owner, that are closed now, lose what was written in them. */
    public static function forget(string $userId): void
    {
        DB::table('family_year_plans')->whereIn('business_id', Business::query()->where('owner_id', $userId)->where('status', 'closed')->select('id'))->update(['data_enc' => null, 'updated_at' => now()]);
    }

    // ------------------------------------------------------------- inside

    /** @param list<array<string, mixed>> $wanted @return list<array{id: string, account_id: string, member_id: ?string, paisa: int, months: list<int>, words: ?string}> */
    private static function lines(Business $business, FamilyYearPlan $plan, array $wanted): array
    {
        $max = (int) config('hisabdali.family.year_lines_max', 40);

        if ($wanted === []) {
            throw new FamilyException('family_year.errors.empty', 'rows');
        }
        if (count($wanted) > $max) {
            throw new FamilyException('family_year.errors.too_many', 'rows', ['max' => Display::number($max)]);
        }

        $headings = Headings::of((string) $business->getKey());
        $old = collect($plan->exists ? $plan->lines() : [])->keyBy('id');
        $members = Members::options($business);
        $out = $taken = [];

        foreach ($wanted as $line) {
            $row = 'rows.'.($line['row'] ?? 0);
            $was = $old->get((string) ($line['id'] ?? ''));
            $member = $line['member_id'] ?? null;

            if (! $headings->has((string) $line['account_id'])) {
                throw new FamilyException('family_year.errors.heading', $row.'.head');
            }
            if ($member !== null && ! isset($members[$member]) && $member !== ($was['member_id'] ?? null)) {
                throw new FamilyException('unknown_member', $row.'.for');
            }

            foreach ($taken[(string) $member] ?? [] as $other) {
                if (in_array($other, $headings->up($line['account_id']), true) || in_array($line['account_id'], $headings->up($other), true)) {
                    throw new FamilyException('family_year.errors.twice', $row.'.head', ['name' => $headings->name($line['account_id'])]);
                }
            }

            $taken[(string) $member][] = (string) $line['account_id'];
            $months = array_values(array_unique(array_filter(array_map(intval(...), (array) ($line['months'] ?? [])), fn (int $m) => $m >= 1 && $m <= 12)));
            sort($months);
            $out[] = ['id' => $was !== null && ! in_array($was['id'], array_column($out, 'id'), true) ? (string) $was['id'] : (string) Str::uuid7(), 'account_id' => (string) $line['account_id'], 'member_id' => $member, 'paisa' => (int) $line['paisa'], 'months' => $months,
                'words' => filled($line['words'] ?? null) ? (string) $line['words'] : null];
        }

        return $out;
    }

    /** @param list<array<string, mixed>> $lines @return list<array<string, mixed>> */
    private static function usualFirst(Headings $headings, array $lines): array
    {
        $first = [];

        foreach (self::FIRST as $code) {
            $row = collect($headings->rows)->firstWhere('code', $code);

            if ($row !== null && $row['offered']) {
                $mine = array_values(array_filter($lines, fn (array $l) => $l['account_id'] === $row['id']));
                $lines = array_values(array_filter($lines, fn (array $l) => $l['account_id'] !== $row['id']));
                array_push($first, ...($mine === [] ? [['account_id' => $row['id'], 'member_id' => null, 'paisa' => null, 'months' => [], 'words' => null]] : $mine));
            }
        }

        return array_slice([...$first, ...$lines], 0, (int) config('hisabdali.family.year_lines_max', 40));
    }

    private static function place(Headings $headings, string $id): int
    {
        $at = array_search($headings->rows[$id]['code'], self::FIRST, true);

        return $at === false ? count(self::FIRST) : $at;
    }
}
