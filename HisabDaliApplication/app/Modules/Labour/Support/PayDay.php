<?php

namespace App\Modules\Labour\Support;

use App\Models\Business;
use App\Modules\Labour\Models\Worker;
use App\Modules\Notifications\Support\Notify;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M07.02, NTF-20 The day a farm pays its workers: a day of the week or of the
 * month, or none (the start). In the morning of that day those who may pay
 * read in the app how many workers are owed wages, after what each holds as
 * an advance (FR-M07.03-14); never a sum or a name, no SMS, once a day.
 * Kept in the settings of the business (labour_pay_day): "w5" is Friday,
 * "m10" the tenth, "m31" the last day of every month. Added by hand (batch 51).
 */
final class PayDay
{
    public const TYPE = 'labour.pay_day';

    private const SETTING = 'labour_pay_day';

    /** @return array<string, string> value => words, for the form: Saturday first, then the days of the month */
    public static function options(): array
    {
        $out = [];

        foreach ([6, 0, 1, 2, 3, 4, 5] as $n) {
            $out['w'.$n] = (string) __('workers.pay_day.week', ['day' => __('workers.pay_day.days.'.$n)]);
        }
        foreach (range(1, 28) as $n) {
            $out['m'.$n] = (string) __('workers.pay_day.month', ['n' => Display::number($n)]);
        }

        return $out + ['m31' => (string) __('workers.pay_day.last')];
    }

    public static function of(Business $business): ?string
    {
        $day = ($business->settings ?? [])[self::SETTING] ?? null;

        return is_string($day) && preg_match('/^(w[0-6]|m([1-9]|1\d|2[0-8]|31))$/', $day) === 1 ? $day : null;
    }

    public static function save(Business $business, ?string $day): void
    {
        DB::transaction(function () use ($business, $day) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $was = self::of($row);

            if ($was === $day) {
                return;
            }

            $row->forceFill(['settings' => [self::SETTING => $day] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $say = fn (?string $d) => $d === null ? __('workers.pay_day.none', [], 'bn') : self::options()[$d];
            Audit::record('agri.labor.pay_day.updated', $row, summary: __('workers.audit_pay_day', ['day' => $say($day)], 'bn'), changes: ['pay_day' => [$was, $day]], business: $row);
        });
    }

    public static function isOn(?string $setting, CarbonImmutable $day): bool
    {
        return match (true) {
            $setting === null => false,
            $setting[0] === 'w' => $day->dayOfWeek === (int) substr($setting, 1),
            default => $day->day === min((int) substr($setting, 1), $day->daysInMonth),
        };
    }

    /** @return int farms told */
    public static function run(): int
    {
        $told = 0;
        $today = CarbonImmutable::now('Asia/Dhaka');

        Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereRaw('settings->>? is not null', [self::SETTING])
            ->orderBy('id')->chunkById(100, function ($businesses) use (&$told, $today) {
                foreach ($businesses as $business) {
                    try {
                        $told += self::isOn(self::of($business), $today) && self::tell($business, $today->toDateString()) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $told;
    }

    public static function tell(Business $business, string $today): bool
    {
        $workers = Worker::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pluck('party_id')->map(strval(...))->all();
        $owed = $workers === [] ? 0 : count(array_filter(WageBook::net((string) $business->getKey(), $workers), fn (int $net) => $net > 0));

        if ($owed === 0) {
            return false;
        }

        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = __('workers.pay_day.notice_title');
                $texts['body'][$locale] = trans_choice('workers.pay_day.notice', $owed, ['n' => Display::number($owed)]);
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, self::TYPE, $texts + ['_dedupe' => $business->getKey().':'.$today], route('panel.wage_advances.index', ['state' => 'owed'], absolute: false)) > 0;
    }
}
