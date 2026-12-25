<?php

namespace App\Modules\RentBills\Support;

use App\Models\Business;
use App\Modules\MessMoney\Support\Months;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\Tenants\Support\Tenancies;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M55.03 In the app, never an SMS: "the bills of this month can be made" on
 * the first morning of a month, and "some rent is late" the day after the day
 * it was to be paid, once a month each. No sum and no name. Nothing is made by
 * itself. Added by hand (batch 34).
 */
final class BillNotices
{
    public const TIME = 'rent.bill_time';

    public const LATE = 'rent.late';

    /** Every morning (routes/console.php). @return int notices */
    public static function run(): int
    {
        $told = 0;

        Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereExists(fn ($q) => $q->selectRaw('1')->from('rent_tenancies')->whereColumn('rent_tenancies.business_id', 'businesses.id'))
            ->orderBy('id')->chunkById(100, function ($all) use (&$told) {
                foreach ($all as $business) {
                    try {
                        $told += self::time($business) + self::late($business);
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $told;
    }

    /** In the first days of a month, so that a morning without the server is made up for; the key makes it once. */
    private static function time(Business $business): int
    {
        $today = RentSettings::today();
        $month = substr($today, 0, 7);

        if ((int) substr($today, 8, 2) > (int) config('hisabdali.rent.bill_notice_days', 3) || ! RentSettings::of($business)['bill_notice']) {
            return 0;
        }

        $billed = DB::table('rent_bills')->where('business_id', $business->getKey())->where('month', $month)->where('kind', 'month')->whereNull('undone_at')->pluck('tenancy_id')->flip();
        $waits = Tenancies::query($business)->now()->where('from_on', '<=', $today)->pluck('id')->contains(fn ($id) => ! isset($billed[$id]));

        return $waits ? self::tell($business, self::TIME, 'bill_time', $month, route('panel.rent_bills.index', ['month' => $month], absolute: false)) : 0;
    }

    /** The day after a due day of this month, for the ones that are late since then. */
    private static function late(Business $business): int
    {
        if (! RentSettings::of($business)['late_notice']) {
            return 0;
        }

        $month = substr(RentSettings::today(), 0, 7);
        $late = RentDues::rows($business, null, true)->contains(fn (object $r) => collect($r->open)->contains(fn (array $o) => str_starts_with($o['day'], $month) && $o['day'] < RentSettings::today()));

        return $late ? self::tell($business, self::LATE, 'late', $month, route('panel.rent_dues.index', absolute: false)) : 0;
    }

    private static function tell(Business $business, string $type, string $words, string $month, string $url): int
    {
        $was = app()->getLocale();
        $texts = [];

        try {
            foreach (['bn', 'en'] as $lang) {
                app()->setLocale($lang);
                $texts['title'][$lang] = (string) __('rent_bills.notice.'.$words.'.title', ['month' => Months::label($month)]);
                $texts['body'][$lang] = (string) __('rent_bills.notice.'.$words.'.body', ['month' => Months::label($month)]);
            }
        } finally {
            app()->setLocale($was);
        }

        return Notify::send($business, null, $type, $texts + ['_dedupe' => $business->getKey().':'.$month], $url);
    }
}
