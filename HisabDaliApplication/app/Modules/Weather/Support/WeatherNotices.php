<?php

namespace App\Modules\Weather\Support;

use App\Models\PlatformAdmin;
use App\Modules\Notifications\Support\Notify;
use App\Support\Access\PlatformRoles;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M28.01 The admins who may change the weather hear of a service that does not work, once a day for each kind of trouble. Added by hand (batch 25). */
final class WeatherNotices
{
    public static function trouble(string $service, string $why): void
    {
        try {
            $roles = PlatformRoles::rolesFor('admin.weather.update');
            $people = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
                ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();

            if ($people === []) {
                return;
            }

            $texts = [];
            foreach (['bn', 'en'] as $locale) {
                $texts['title'][$locale] = (string) __('weather_admin.notice.title', [], $locale);
                $texts['body'][$locale] = (string) __('weather_admin.notice.body', ['service' => __('weather_admin.services.'.$service.'.name', [], $locale), 'why' => __('weather_admin.faults.'.$why, [], $locale)], $locale);
            }

            Notify::send(null, $people, 'weather.trouble', $texts + ['_dedupe' => $service.':'.$why.':'.Services::today()], route('admin.weather.index', absolute: false));
        } catch (Throwable $e) {
            Log::warning('weather.notice failed', ['why' => $why, 'error' => $e->getMessage()]);
        }
    }
}
