<?php

namespace App\Modules\ServiceProviders\Support;

use App\Models\PlatformAdmin;
use App\Modules\Notifications\Support\Notify;
use App\Modules\ServiceProviders\Models\Provider;
use App\Support\Access\PlatformRoles;
use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M81.02, M81.10 Who hears of what: the business when an admin decided (service.provider_state), the admins when a page was sent (service.for_support). One that fails never undoes the step. Added by hand (batch 22). */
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

    /** M81.10 What came of a check, or what is needed soon; for the business. @param Closure(string): array<string, string> $values by language */
    public static function checks(Provider $provider, string $key, Closure $values): void
    {
        self::send($provider, false, $key, $values, route('panel.service_checks.index', absolute: false), 'service_provider_checks.notice.');
    }

    /** M81.10 A paper or a new kind of service waits; once a day for each provider. */
    public static function toCheck(Provider $provider): void
    {
        self::send($provider, true, 'to_check', [], route('admin.service_providers.show', $provider->getKey(), absolute: false), 'service_provider_checks.notice.', 'admin.service_provider.check', now('Asia/Dhaka')->toDateString());
    }

    /** @param array<string, string>|Closure(string): array<string, string> $values */
    private static function send(Provider $provider, bool $toAdmins, string $key, array|Closure $values, string $url, string $words = 'service_providers.notice.', string $permission = 'admin.service_provider.decide', ?string $once = null): void
    {
        try {
            $people = null;

            if ($toAdmins) {
                $roles = PlatformRoles::rolesFor($permission);
                $people = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
                    ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();

                if ($people === []) {
                    return;
                }
            }

            $texts = [];
            foreach (['bn', 'en'] as $locale) {
                foreach (['title', 'body'] as $part) {
                    $texts[$part][$locale] = strtr((string) __($words.$key.'.'.$part, ['name' => $provider->name, 'number' => $provider->number] + ($values instanceof Closure ? $values($locale) : $values), $locale), '{}', '()');
                }
            }

            Notify::send($toAdmins ? null : $provider->business()->first(), $people, $toAdmins ? 'service.for_support' : 'service.provider_state', $texts + ['_dedupe' => mb_substr($key.':'.$provider->getKey().':'.($once ?? now()->format('Uu')), 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('service_providers.notice failed', ['key' => $key, 'error' => $e->getMessage()]);
        }
    }
}
