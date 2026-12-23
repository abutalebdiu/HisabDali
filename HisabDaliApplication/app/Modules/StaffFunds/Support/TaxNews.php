<?php

namespace App\Modules\StaffFunds\Support;

use App\Models\Business;
use App\Modules\Hr\Support\Employees;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * M79.10 The last day to deposit tax kept from salaries comes near, and once
 * more when it is over: a notice for those who write the deposits. In the
 * app and push, never an SMS and never how much. Added by hand (batch 26).
 */
final class TaxNews
{
    /** @return int notices */
    public static function run(): int
    {
        $told = 0;

        Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereExists(fn ($q) => $q->selectRaw('1')->from('staff_tax_rows')->whereColumn('staff_tax_rows.business_id', 'businesses.id')->whereNull('undone_at')->where('tax_paisa', '>', 0))
            ->orderBy('id')->chunkById(100, function ($businesses) use (&$told) {
                foreach ($businesses as $business) {
                    try {
                        $told += self::tell($business);
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $told;
    }

    public static function tell(Business $business): int
    {
        $today = Employees::today();
        $soon = Carbon::parse($today)->addDays((int) FundSettings::get('news_days'))->toDateString();
        $n = 0;

        foreach (TaxDeposits::months($business) as $month) {
            if ($month['left'] <= 0 || $month['last_day'] > $soon) {
                continue;
            }

            $which = $month['late'] ? 'late' : 'soon';
            $texts = [];
            $now = app()->getLocale();

            try {
                foreach (['bn', 'en'] as $locale) {
                    app()->setLocale($locale);
                    $fill = ['month' => Display::digits(substr($month['month'], 5, 2).'-'.substr($month['month'], 0, 4)), 'day' => Display::date(Carbon::parse($month['last_day']))];
                    $texts['title'][$locale] = __('salary_tax.notice.'.$which.'.title');
                    $texts['body'][$locale] = __('salary_tax.notice.'.$which.'.body', $fill);
                }
            } finally {
                app()->setLocale($now);
            }

            // Once before the day and once after it.
            $n += Notify::send($business, null, 'staff_fund.tax_due', $texts + ['_dedupe' => $business->getKey().':'.$month['month'].':'.$which], route('panel.staff_funds.deposits.index', absolute: false)) > 0 ? 1 : 0;
        }

        return $n;
    }
}
