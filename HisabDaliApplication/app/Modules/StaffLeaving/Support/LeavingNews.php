<?php

namespace App\Modules\StaffLeaving\Support;

use App\Models\Business;
use App\Modules\Hr\Support\Employees;
use App\Modules\Notifications\Support\Notify;
use App\Modules\StaffLeaving\Models\StaffLeaving;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M79.11 The last day to pay somebody who left comes near: a notice in the
 * app some days before, on the day, and once when it is over, to those who
 * may see settlements; the number only, never whose and never how much. Not
 * for one that is paid or has nothing to pay. The steps are days left, so a
 * day the server was off is made up for, and each is told once. Added by
 * hand (batch 26).
 */
final class LeavingNews
{
    /** @return int settlements told about */
    public static function run(): int
    {
        $steps = array_map('intval', (array) LeavingSettings::get('remind_days'));
        $today = CarbonImmutable::parse(Employees::today());
        $told = 0;
        $rows = StaffLeaving::query()->withoutGlobalScope('business')->whereIn('state', [...StaffLeaving::OPEN, StaffLeaving::APPROVED])
            ->whereBetween('pay_by', [$today->subDays((int) LeavingSettings::get('remind_over_days'))->toDateString(), $today->addDays(max(0, ...$steps))->toDateString()])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'staff_leavings.business_id')->where('module', 'M79')->where('enabled', true));

        foreach ($rows->lazyById(200) as $row) {
            try {
                if ($row->isApproved() && Settlements::paid([$row])[(string) $row->getKey()] >= Settlements::toPay($row)) {
                    continue;
                }

                $left = (int) $today->diffInDays(CarbonImmutable::parse($row->pay_by->toDateString()), false);
                $told += DB::transaction(fn () => self::tell($row, $left, min(array_filter($steps, fn (int $s) => $left <= $s)))) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(StaffLeaving $row, int $left, int $step): bool
    {
        $business = Business::query()->whereNotIn('status', ['suspended', 'closed'])->find($row->business_id);

        if ($business === null) {
            return false;
        }

        $texts = [];
        $here = app()->getLocale();

        foreach (['bn', 'en'] as $locale) {
            app()->setLocale($locale);
            $texts['title'][$locale] = (string) __('staff_leaving.news.title');
            $texts['body'][$locale] = (string) __('staff_leaving.news.'.($left < 0 ? 'over' : ($left === 0 ? 'today' : 'soon')), ['number' => Display::digits($row->number), 'day' => Display::date($row->pay_by), 'left' => Display::number($left)]);
        }

        app()->setLocale($here);

        return Notify::send($business, null, 'staff_leaving.pay_due', $texts + ['_dedupe' => $row->getKey().':'.$row->pay_by->toDateString().':'.($left < 0 ? 'over' : $step)], route('panel.staff_leaving.show', $row, absolute: false)) > 0;
    }
}
