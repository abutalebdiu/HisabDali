<?php

namespace App\Modules\FarmCases\Support;

use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Modules\FarmCases\Models\FarmCase;
use App\Modules\Notifications\Support\Notify;
use App\Support\Access\PlatformRoles;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M27.04 Who hears of what: the people of the business who may see the
 * questions (farm_case.answer) and the experts (farm_case.for_expert). In
 * the app only, never an SMS; what was written is never in a notice, and one
 * that fails undoes nothing. Words: lang farm_cases.notice.*. Added by hand
 * (batch 25).
 */
final class CaseNotices
{
    /** answered, asked_back, ended or outcome. */
    public static function farm(FarmCase $case, string $key): void
    {
        $business = Business::query()->find($case->business_id);

        if ($business !== null) {
            self::send($business, null, 'farm_case.answer', 'farm.'.$key, $case, route('panel.farm_cases.show', $case, absolute: false));
        }
    }

    /** sent, replied, handed or late; to the one who has the question, else to all who may answer. */
    public static function experts(FarmCase $case, string $key): void
    {
        $to = $case->expert_id !== null ? [(string) $case->expert_id] : array_keys(self::who());

        if ($to !== []) {
            self::send(null, $to, 'farm_case.for_expert', 'expert.'.$key, $case, route('admin.farm_cases.show', $case, absolute: false));
        }
    }

    /** Active admins who may answer: user id => name. @return array<string, string> */
    public static function who(): array
    {
        $roles = PlatformRoles::rolesFor('admin.farm_case.answer');

        return PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->whereNotNull('user_id')->orderBy('name')->get(['user_id', 'name', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->mapWithKeys(fn (PlatformAdmin $a) => [(string) $a->user_id => (string) $a->name])->all();
    }

    /** @param list<string>|null $userIds */
    private static function send(?Business $business, ?array $userIds, string $type, string $key, FarmCase $case, string $url): void
    {
        $texts = [];
        foreach (['bn', 'en'] as $locale) {
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('farm_cases.notice.'.$key.'.'.$part, ['number' => $case->number, 'crop' => (string) ($locale === 'en' ? $case->crop?->name_en : $case->crop?->name_bn)], $locale), '{}', '()');
            }
        }

        try {
            Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr($key.':'.$case->getKey().':'.$case->last_no, 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('farm_cases.notice failed', ['type' => $type, 'key' => $key, 'error' => $e->getMessage()]);
        }
    }
}
