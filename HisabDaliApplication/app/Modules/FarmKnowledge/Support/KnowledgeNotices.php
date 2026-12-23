<?php

namespace App\Modules\FarmKnowledge\Support;

use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Models\KnowledgeReport;
use App\Modules\Notifications\Support\Notify;
use App\Support\Access\PlatformRoles;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M27.03 What the admins hear about entries (farm_knowledge.for_admin). One that fails never undoes the step. Added by hand (batch 25), like IdentityNotices. */
final class KnowledgeNotices
{
    /** To all who may check it: not to those who wrote it. */
    public static function sent(KnowledgeEntry $entry): void
    {
        self::send(array_values(array_diff(self::admins('admin.farm_knowledge.approve'), (array) $entry->writers)), 'sent', ['name' => $entry->name_bn],
            $entry->getKey().':'.$entry->rev.':'.$entry->sent_at?->timestamp, route('admin.farm_knowledge.show', $entry, absolute: false));
    }

    public static function givenBack(KnowledgeEntry $entry, User $by): void
    {
        $writers = array_diff(array_intersect(self::admins('admin.farm_knowledge.update'), (array) $entry->writers), [(string) $by->getKey()]);
        self::send(array_values($writers), 'given_back', ['name' => $entry->name_bn], $entry->getKey().':'.$entry->sent_at?->timestamp, route('admin.farm_knowledge.show', $entry, absolute: false));
    }

    public static function reported(KnowledgeReport $report, KnowledgeEntry $entry): void
    {
        self::send(self::admins('admin.farm_knowledge.update'), 'reported', ['name' => $entry->name_bn], (string) $report->getKey(), route('admin.farm_knowledge.reports', absolute: false));
    }

    /** soon or outdated: one notice for all of the day. */
    public static function toCheck(string $key, int $count): void
    {
        self::send(self::admins('admin.farm_knowledge.approve'), $key, ['count' => $count], KnowledgeEntry::today(), route('admin.farm_knowledge.index', ['state' => $key === 'soon' ? 'due' : 'outdated'], absolute: false));
    }

    /** @return list<string> user ids */
    private static function admins(string $permission): array
    {
        $roles = PlatformRoles::rolesFor($permission);

        return PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();
    }

    /** @param list<string> $userIds @param array<string, string|int> $values */
    private static function send(array $userIds, string $key, array $values, string $subject, string $url): void
    {
        if ($userIds === []) {
            return;
        }

        $texts = [];
        $was = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $fill = array_map(fn (string|int $v) => is_int($v) ? Display::number($v) : $v, $values);

                foreach (['title', 'body'] as $part) {
                    $texts[$part][$locale] = strtr((string) __('farm_knowledge.notice.'.$key.'.'.$part, $fill), '{}', '()');
                }
            }
        } finally {
            app()->setLocale($was);
        }

        DB::afterCommit(function () use ($userIds, $key, $texts, $subject, $url) {
            try {
                Notify::send(null, $userIds, 'farm_knowledge.for_admin', $texts + ['_dedupe' => mb_substr($key.':'.$subject, 0, 80)], $url);
            } catch (Throwable $e) {
                Log::warning('farm_knowledge.notice failed', ['key' => $key, 'error' => $e->getMessage()]);
            }
        });
    }
}
