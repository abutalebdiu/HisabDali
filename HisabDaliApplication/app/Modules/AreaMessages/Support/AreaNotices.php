<?php

namespace App\Modules\AreaMessages\Support;

use App\Models\PlatformAdmin;
use App\Modules\AreaMessages\Models\AreaMessage;
use App\Modules\Notifications\Support\Notify;
use App\Support\Access\PlatformRoles;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M22.05 What the admins hear: a message waits for a second one; it came back to its writer. Added by hand (batch 18). */
final class AreaNotices
{
    public static function asked(AreaMessage $message): void
    {
        $roles = PlatformRoles::rolesFor('admin.area_message.approve');
        $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)
            ->reject(fn (string $id) => in_array($id, [(string) $message->created_by, (string) $message->written_by, (string) $message->asked_by], true))->values()->all();
        self::send($admins, $message, 'asked');
    }

    public static function rejected(AreaMessage $message): void
    {
        self::send(array_values(array_filter([(string) $message->written_by])), $message, 'rejected');
    }

    /** @param list<string> $userIds */
    private static function send(array $userIds, AreaMessage $message, string $key): void
    {
        if ($userIds === []) {
            return;
        }

        $texts = [];
        foreach (['bn', 'en'] as $locale) {
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('area_messages.notice.'.$key.'.'.$part, ['title' => $message->title_bn, 'reason' => (string) $message->reason, 'count' => Display::digits((string) ($message->expected['people'] ?? 0))], $locale), '{}', '()');
            }
        }

        DB::afterCommit(function () use ($userIds, $message, $key, $texts) {
            try {
                Notify::send(null, $userIds, 'area.for_admin', $texts + ['_dedupe' => $key.':'.$message->getKey().':'.now()->timestamp], route('admin.area_messages.show', $message, absolute: false));
            } catch (Throwable $e) {
                Log::warning('area_messages.notice failed', ['key' => $key, 'error' => $e->getMessage()]);
            }
        });
    }
}
