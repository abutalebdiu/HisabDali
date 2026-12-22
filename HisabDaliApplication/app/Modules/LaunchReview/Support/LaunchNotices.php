<?php

namespace App\Modules\LaunchReview\Support;

use App\Models\PlatformAdmin;
use App\Modules\LaunchReview\Models\LaunchFinding;
use App\Modules\LaunchReview\Models\LaunchReview;
use App\Modules\Notifications\Support\Notify;
use App\Support\Access\PlatformRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M26.05 What the admins hear of the review: a signature is wanted, something grave was found, it soon ends, a finding is late. Added by hand (batch 18). */
final class LaunchNotices
{
    public static function second(string $firstId): void
    {
        self::send(array_values(array_diff(self::signers(), [$firstId])), 'second', [], now()->toDateString(), 'admin.launch_review.index');
    }

    public static function grave(LaunchFinding $finding, int $count): void
    {
        self::send(self::signers(), 'grave', ['number' => $finding->number, 'count' => $count], (string) $finding->getKey().$finding->severity, 'admin.launch_review.findings.index');
    }

    public static function ends(LaunchReview $review, int $left): void
    {
        self::send(self::signers(), 'ends', ['count' => $left], $review->getKey().':'.$left, 'admin.launch_review.index');
    }

    public static function late(string $ownerId, int $count, string $day): void
    {
        self::send([$ownerId], 'late', ['count' => $count], $day, 'admin.launch_review.findings.index');
    }

    /** @return list<string> */
    private static function signers(): array
    {
        $roles = PlatformRoles::rolesFor('admin.launch_review.sign');

        return PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])
            ->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();
    }

    /** @param list<string> $userIds @param array<string, string|int> $values */
    private static function send(array $userIds, string $key, array $values, string $dedupe, string $route): void
    {
        if ($userIds === []) {
            return;
        }

        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = (string) __('launch_review.notice.'.$key.'.'.$part, array_map(fn ($v) => $locale === 'bn' && is_int($v) ? strtr((string) $v, ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']) : (string) $v, $values), $locale);
            }
        }

        DB::afterCommit(function () use ($userIds, $key, $texts, $dedupe, $route) {
            try {
                Notify::send(null, $userIds, 'launch.for_admin', $texts + ['_dedupe' => mb_substr('launch:'.$key.':'.$dedupe, 0, 80)], route($route, absolute: false));
            } catch (Throwable $e) {
                Log::warning('launch_review.notice failed', ['key' => $key, 'error' => $e->getMessage()]);
            }
        });
    }
}
