<?php

namespace App\Modules\Warranties\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Warranties\Models\WarrantyClaim;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M63.02 One notice in the app in the morning, at most, when things are at a service centre longer than the shop waits: how many, no name, no number. Added by hand (batch 38). */
final class ClaimNews
{
    public const TYPE = 'phone_shop.claims';

    /** @return int notices */
    public static function run(?string $today = null): int
    {
        $today ??= Warranties::today();
        $told = 0;

        foreach (DB::table('warranty_claims')->where('state', WarrantyClaim::SENT)->distinct()->orderBy('business_id')->pluck('business_id') as $id) {
            // One shop that fails does not hold up the others.
            try {
                $business = Business::query()->where('status', 'active')->find($id);
                $n = $business === null || ! ModuleSwitch::on($business, 'M63') ? 0 : Claims::late($business, $today)->count();
                $n > 0 && Notify::send($business, null, self::TYPE, self::words($n) + ['_dedupe' => $id.':'.$today], route('panel.warranty_claims.index', ['state' => 'late'], absolute: false)) > 0 && $told++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    /** @return array{title: array<string, string>, body: array<string, string>} */
    private static function words(int $n): array
    {
        $out = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $out['title'][$locale] = (string) __('warranty_claims.notice.title');
                $out['body'][$locale] = (string) __('warranty_claims.notice.body', ['n' => Display::number($n)]);
            }
        } finally {
            app()->setLocale($now);
        }

        return $out;
    }
}
