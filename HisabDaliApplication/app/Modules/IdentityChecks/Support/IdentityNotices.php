<?php

namespace App\Modules\IdentityChecks\Support;

use App\Models\PlatformAdmin;
use App\Modules\IdentityChecks\Models\IdentityCheck;
use App\Modules\Notifications\Support\Notify;
use App\Support\Access\PlatformRoles;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M80.13 Who hears of what: the person (identity.for_person) and the admins
 * who decide (identity.for_support). Words: lang identity_checks.notice.*.
 * No name, no number and no birth date is ever in a notice. One that fails
 * never undoes the step. Added by hand (batch 22).
 */
final class IdentityNotices
{
    /** verified, refused or ended; after the step is kept. */
    public static function person(IdentityCheck $check, string $key): void
    {
        self::send([(string) $check->user_id], 'identity.for_person', 'person.'.$key, $check, fn (string $locale) => ['why' => (string) $check->reasonLabel($locale), 'note' => $check->note === null ? '' : ' '.$check->note], route('account.verify', absolute: false));
    }

    /** sent or nid_used; the one who asked is not told about it as an admin. */
    public static function support(IdentityCheck $check, string $key): void
    {
        $roles = PlatformRoles::rolesFor('admin.identity.review');
        $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->where('user_id', '!=', $check->user_id)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();
        self::send($admins, 'identity.for_support', 'support.'.$key, $check, fn () => [], route('admin.identity_checks.show', $check, absolute: false));
    }

    /** @param list<string> $userIds @param \Closure(string): array<string, string> $values */
    private static function send(array $userIds, string $type, string $key, IdentityCheck $check, \Closure $values, string $url): void
    {
        if ($userIds === []) {
            return;
        }

        $texts = [];
        foreach (['bn', 'en'] as $locale) {
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('identity_checks.notice.'.$key.'.'.$part, ['number' => $check->number] + $values($locale), $locale), '{}', '()');
            }
        }

        try {
            Notify::send(null, $userIds, $type, $texts + ['_dedupe' => mb_substr($key.':'.$check->getKey(), 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('identity_checks.notice failed', ['type' => $type, 'key' => $key, 'error' => $e->getMessage()]);
        }
    }
}
