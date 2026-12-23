<?php

namespace App\Modules\ServiceProviders\Support;

use App\Models\PlatformAdmin;
use App\Modules\Notifications\Support\Notify;
use App\Modules\ServiceProviders\Models\Provider;
use App\Support\Access\PlatformRoles;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M81.02 Who hears of what: the business when an admin decided (service.provider_state), the admins when a page was sent (service.for_support). One that fails never undoes the step. Added by hand (batch 22). */
final class ProviderNotices
{
    public static function decided(Provider $provider, string $decision, ?string $reason): void
    {
        self::send($provider, false, $decision, ['why' => (string) $reason], route('panel.service_provider.show', absolute: false));
    }

    public static function support(Provider $provider): void
    {
        self::send($provider, true, 'sent', [], route('admin.service_providers.show', $provider->getKey(), absolute: false));
    }

    /** @param array<string, string> $values */
    private static function send(Provider $provider, bool $toAdmins, string $key, array $values, string $url): void
    {
        try {
            $people = null;

            if ($toAdmins) {
                $roles = PlatformRoles::rolesFor('admin.service_provider.decide');
                $people = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
                    ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();

                if ($people === []) {
                    return;
                }
            }

            $texts = [];
            foreach (['bn', 'en'] as $locale) {
                foreach (['title', 'body'] as $part) {
                    $texts[$part][$locale] = strtr((string) __('service_providers.notice.'.$key.'.'.$part, ['name' => $provider->name, 'number' => $provider->number] + $values, $locale), '{}', '()');
                }
            }

            Notify::send($toAdmins ? null : $provider->business()->first(), $people, $toAdmins ? 'service.for_support' : 'service.provider_state', $texts + ['_dedupe' => mb_substr($key.':'.$provider->getKey().':'.now()->format('U'), 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('service_providers.notice failed', ['key' => $key, 'error' => $e->getMessage()]);
        }
    }
}
