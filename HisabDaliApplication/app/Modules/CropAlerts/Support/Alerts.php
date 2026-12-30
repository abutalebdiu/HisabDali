<?php

namespace App\Modules\CropAlerts\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CropAlerts\Models\CropAlert;
use App\Modules\CropAlerts\Models\CropAlertPerson;
use App\Modules\CropAlerts\Models\CropAlertRound;
use App\Modules\Notifications\Support\Audience;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M28.02 The rounds of the alerts and the only writer of crop_alerts.
 *
 *  - run(): the job of every hour. From the hour of the business on, one
 *    look of the evening; and once a day, between the looks, a sudden one
 *    when the forecast tells of a storm within a day;
 *  - a round is one row a day and kind (unique), so two runs at once, or a
 *    server that starts again, never tell a thing twice;
 *  - the notice goes out after the round is written; one that failed is
 *    tried again by the next run of that day. SMS are only lined up here.
 *
 * Added by hand (batch 25).
 */
final class Alerts
{
    public const TYPE = 'crop.alert';

    public const VIEW_KEY = 'agri.weather.forecast.view';

    public const CALENDAR_KEY = 'agri.crop_cycle.schedule.view';

    /** @return array{evening: int, sudden: int} businesses told */
    public static function run(): array
    {
        $done = ['evening' => 0, 'sudden' => 0];
        $hour = AlertSettings::now()->hour;

        self::businesses()->chunkById(100, function ($businesses) use (&$done, $hour) {
            foreach ($businesses as $business) {
                $set = AlertSettings::of($business);

                foreach (self::due($set, $hour) as $kind) {
                    try {
                        $done[$kind] += self::look($business, $kind) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            }
        });

        return $done;
    }

    /** Which looks are due at this hour. @param array<string, mixed> $set @return list<string> */
    private static function due(array $set, int $hour): array
    {
        if ((int) $set['notice'] !== 1) {
            return [];
        }

        // Nobody is told of the evening late in the night when the server was off.
        return array_values(array_filter([
            $hour >= (int) $set['hour'] && $hour <= (int) AlertSettings::get('hour_last') ? CropAlertRound::EVENING : null,
            (int) $set['sudden'] === 1 ? CropAlertRound::SUDDEN : null,
        ]));
    }

    /** One look at one business. True when people were told. */
    public static function look(Business $business, string $kind): bool
    {
        if (! self::isOpen($business)) {
            return false;
        }

        $today = AlertSettings::today();
        $round = CropAlertRound::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('day', $today)->where('kind', $kind)->first();

        if ($round === null) {
            $look = new AlertLook($business, $today);
            $found = $kind === CropAlertRound::EVENING ? $look->evening() : $look->sudden();

            // A quiet hour of the day leaves no row: the storm may still come up later.
            if ($kind === CropAlertRound::SUDDEN && $found === []) {
                return false;
            }

            $round = self::write($business, $kind, $today, $found);
        }

        return $round !== null && $round->found > 0 && $round->told_at === null && self::tell($business, $round, $today);
    }

    /** @param list<array<string, mixed>> $found */
    private static function write(Business $business, string $kind, string $today, array $found): ?CropAlertRound
    {
        return DB::transaction(function () use ($business, $kind, $today, $found) {
            $id = (string) Str::uuid7();
            $now = now();

            // Only the run that made the row goes on.
            if (DB::table('crop_alert_rounds')->insertOrIgnore(['id' => $id, 'business_id' => $business->getKey(), 'day' => $today, 'kind' => $kind, 'created_at' => $now, 'updated_at' => $now]) !== 1) {
                return null;
            }

            $count = 0;

            foreach ($found as $one) {
                $count += DB::table('crop_alerts')->insertOrIgnore(array_replace($one, [
                    'id' => (string) Str::uuid7(), 'business_id' => $business->getKey(), 'crop_alert_round_id' => $id, 'day' => $today, 'state' => CropAlert::NEW,
                    'data' => json_encode((object) $one['data'], JSON_UNESCAPED_UNICODE), 'created_at' => $now, 'updated_at' => $now,
                ]));

                // The newest word about a piece of work is the one that counts.
                if ($one['kind'] === CropAlert::TASK) {
                    self::rows($business)->where('schedule_occurrence_id', $one['schedule_occurrence_id'])->where('kind', CropAlert::TASK)->where('crop_alert_round_id', '!=', $id)
                        ->whereIn('state', [CropAlert::NEW, CropAlert::LATER])->update(['state' => CropAlert::SEEN, 'state_at' => $now, 'updated_at' => $now]);
                }
            }

            if ($kind === CropAlertRound::EVENING) {
                $count += self::again($business, $id, $today);
            }

            $round = CropAlertRound::query()->withoutGlobalScope('business')->findOrFail($id);
            $round->forceFill(['found' => $count])->save();

            if ($count > 0) {
                AlertSms::line($business, $round);
            }

            return $round;
        });
    }

    /** What somebody put off with "later" and is not over comes again. */
    private static function again(Business $business, string $roundId, string $today): int
    {
        $rows = self::rows($business)->where('state', CropAlert::LATER)->where('day', '>=', AlertSettings::now()->subDays((int) AlertSettings::get('later_days'))->toDateString())
            ->where(fn ($q) => $q->whereNull('crop_alert_round_id')->orWhere('crop_alert_round_id', '!=', $roundId))->forReading()->get()->reject(fn (CropAlert $a) => $a->isOver($today));

        foreach ($rows as $row) {
            $row->forceFill(['state' => CropAlert::NEW, 'state_at' => null, 'state_by' => null, 'crop_alert_round_id' => $roundId])->save();
        }

        return $rows->count();
    }

    /** One notice for everything; who may not see the crop calendar hears only of the dangers. */
    private static function tell(Business $business, CropAlertRound $round, string $today): bool
    {
        $alerts = self::ofRound($round, $today);
        $all = array_keys(Audience::resolve($business, null, ['permission' => self::VIEW_KEY]));
        $calendar = array_keys(Audience::resolve($business, null, ['permission' => self::CALENDAR_KEY]));
        $told = 0;

        foreach ([[array_values(array_intersect($all, $calendar)), $alerts], [array_values(array_diff($all, $calendar)), $alerts->where('kind', CropAlert::DANGER)->values()]] as [$people, $which]) {
            if ($people === [] || $which->isEmpty()) {
                continue;
            }

            $texts = [];

            foreach (['bn', 'en'] as $locale) {
                foreach (AlertWords::in($locale, fn () => AlertWords::notice($which, $today)) as $part => $text) {
                    $texts[$part][$locale] = $text;
                }
            }

            $told += Notify::send($business, $people, self::TYPE, $texts + ['_dedupe' => (string) $round->getKey()], route('panel.crop_alerts.index', absolute: false));
        }

        $round->forceFill(['told_at' => now()])->save();

        return $told > 0;
    }

    /** The alerts of a round that still matter, the worst first. @return Collection<int, CropAlert> */
    public static function ofRound(CropAlertRound $round, string $today): Collection
    {
        return CropAlert::query()->withoutGlobalScope('business')->where('crop_alert_round_id', $round->getKey())->forReading()->get()
            ->reject(fn (CropAlert $a) => $a->isOver($today))
            ->sortBy(fn (CropAlert $a) => [array_search($a->kind, CropAlert::KINDS, true), 9 - $a->severity, $a->for_day->toDateString(), (string) $a->getKey()])->values();
    }

    /** Somebody pressed "seen", "done" or "later". */
    public static function mark(CropAlert $alert, string $state, ?User $user): void
    {
        if (! in_array($state, CropAlert::MARKS, true)) {
            throw new AlertException('mark');
        }

        $alert->forceFill(['state' => $state, 'state_at' => now(), 'state_by' => $user?->getKey()])->save();
    }

    /** M28 and the crops themselves (M06) are on, and the business is alive. */
    public static function isOpen(Business $business): bool
    {
        return ! in_array($business->status, ['suspended', 'closed'], true) && ModuleSwitch::allOn($business, ['M28', 'agri.crop_cycle']);
    }

    /** The job of the night: what is long over goes. */
    public static function purge(): int
    {
        $cut = \App\Support\Privacy\Retention::before('messages', AlertSettings::now()->subMonths((int) AlertSettings::get('keep_months')))->toDateString();
        \App\Support\Privacy\Retention::free(DB::table('crop_alerts'), 'messages', 'business_id')->where('day', '<', $cut)->delete();

        return \App\Support\Privacy\Retention::free(DB::table('crop_alert_rounds'), 'messages', 'business_id')->where('day', '<', $cut)->delete();
    }

    /** Somebody deletes the account: no SMS goes there any more. The alerts are about crops, not people. */
    public static function forget(string $userId): void
    {
        CropAlertPerson::query()->withoutGlobalScope('business')->whereIn('membership_id', DB::table('memberships')->where('user_id', $userId)->select('id'))->delete();
        // The person's own businesses are closed: nobody gets anything from them.
        CropAlertPerson::query()->withoutGlobalScope('business')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->select('id'))->delete();
    }

    private static function businesses(): Builder
    {
        return Business::query()->whereNotIn('status', ['suspended', 'closed'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M28')->where('enabled', true))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('operations')->whereColumn('operations.business_id', 'businesses.id')->where('operation_type', 'crop_cycle'))
            ->orderBy('id');
    }

    private static function rows(Business $business): Builder
    {
        return CropAlert::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }
}
