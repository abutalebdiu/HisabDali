<?php

namespace App\Modules\HotelGuests\Support;

use App\Models\Business;
use App\Modules\HotelGuests\Models\HotelGuest;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M69.03 A notice in the app when a foreign guest is in the house for more than some hours (setting, 18) and form D is not marked as sent: how many, never who. Each guest once. Nothing is sent to an office by the software. Added by hand (batch 41). */
final class FormNews
{
    /** @return int hotels told */
    public static function run(): int
    {
        $hours = max(1, (int) GuestSettings::get('form_d_hours'));
        $told = 0;
        $late = HotelGuest::query()->withoutGlobalScope('business')->where('foreign', true)->whereNull('form_d_on')->whereNull('form_d_told_at')->whereNull('out_at')->where('in_at', '<=', now()->subHours($hours))
            ->whereHas('stay', fn ($q) => $q->where('state', HotelStay::IN))->get(['id', 'business_id'])->groupBy(fn (HotelGuest $g) => (string) $g->business_id);

        foreach ($late as $id => $guests) {
            // One hotel that fails does not hold up the others.
            try {
                $business = Business::query()->whereNotIn('status', ['suspended', 'closed'])->find($id);

                if ($business === null || ! in_array('M69', $business->enabledModules(), true)) {
                    continue;
                }

                $ids = $guests->modelKeys();
                sort($ids);
                $told += self::tell($business, count($ids), $hours, sha1(implode(',', $ids))) ? 1 : 0;
                DB::table('hotel_guests')->whereIn('id', $ids)->update(['form_d_told_at' => now()]);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(Business $business, int $n, int $hours, string $key): bool
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('hotel_guests.form_d.news_title');
                $texts['body'][$locale] = (string) __('hotel_guests.form_d.news_body', ['n' => Display::number($n), 'h' => Display::number($hours)]);
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'hotel.form_d', $texts + ['_dedupe' => $business->getKey().':'.$key], route('panel.hotel_desk.index', absolute: false)) > 0;
    }
}
