<?php

namespace App\Modules\ServiceMembers\Support;

use App\Models\PlatformAdmin;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Modules\ServiceMembers\Models\ServiceMembership;
use App\Support\Access\PlatformRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M81.16 What the buyer of a membership and the finance admins hear in the app, in both languages, after the step is kept. A notice that fails undoes nothing. Added by hand (batch 48). */
final class MemberNotices
{
    /** @param string $key paid, paid_ahead, refused, ending, ended, back_done @param array<string, string> $more */
    public static function buyer(ServiceMembership $row, string $key, array $more = [], string $again = ''): void
    {
        self::send([(string) $row->user_id], 'service.for_buyer', $key, $row, $more, $row->getKey().$again, route($key === 'ending' ? 'account.service_membership' : 'account.service_membership.show', $key === 'ending' ? [] : $row, false));
    }

    /** A payment sent by hand waits to be compared. */
    public static function finance(ServiceMembership $row, string $paymentId): void
    {
        $roles = PlatformRoles::rolesFor('admin.service_member.update');
        $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();

        self::send($admins, 'payment.for_finance', 'admin_sent', $row, [], $paymentId, route('admin.service_members.show', $row, false));
    }

    /**
     * @param  list<string>  $userIds
     * @param  array<string, string>  $more
     */
    private static function send(array $userIds, string $type, string $key, ServiceMembership $row, array $more, string $subject, string $path): void
    {
        if ($userIds === []) {
            return;
        }

        $texts = [];
        $was = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $fill = $more + ['number' => (string) $row->number, 'amount' => $row->totalText(), 'from' => ServiceMembership::day($row->starts_on), 'until' => ServiceMembership::day($row->lastDay()), 'back' => Money::show((int) $row->back_paisa)];

                foreach (['title', 'body'] as $part) {
                    // The template marks its places with {}: what people wrote must not look like one.
                    $texts[$part][$locale] = strtr(trim((string) __('service_members.notice.'.$key.'.'.$part, $fill)), '{}', '()');
                }
            }
        } finally {
            app()->setLocale($was);
        }

        DB::afterCommit(function () use ($userIds, $type, $key, $texts, $subject, $path) {
            try {
                Notify::send(null, $userIds, $type, $texts + ['_dedupe' => mb_substr('member.'.$key.':'.$subject, 0, 80)], $path);
            } catch (Throwable $e) {
                Log::warning('service_members.notice failed', ['key' => $key, 'error' => $e->getMessage()]);
            }
        });
    }
}
