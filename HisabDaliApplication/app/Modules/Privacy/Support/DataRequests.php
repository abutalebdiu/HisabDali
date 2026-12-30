<?php

namespace App\Modules\Privacy\Support;

use App\Models\User;
use App\Modules\AccountSecurity\Support\Notice;
use App\Modules\Privacy\Models\DataRequest;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M26.04 Data requests: a copy of one's data (export) or deletion of some
 * of it (delete), worked by support on /admin/data-requests. Added by hand.
 * Status flow received → in_progress → done, or refused with a reason, at
 * any open step. Due dates from config privacy.request_due_days (30 days
 * each, stand-in until the lawyer confirms the PDPA time limit, LEG-12).
 * The person can make a copy alone too (M26.07, /account/my-data); "done"
 * here means support did what was asked and wrote it in the note. The answer
 * reaches the person in the app (batch 49). Deletion of the whole account is
 * not done here: that is AccountDeletion, which the person starts.
 */
class DataRequests
{
    public static function dueDays(string $type): int
    {
        return (int) config('hisabdali.privacy.request_due_days.'.$type, 30);
    }

    /** One open request of each kind per person: a second one returns the open one. */
    public static function create(User $user, string $type, ?string $note, string $channel = 'web'): DataRequest
    {
        return DB::transaction(function () use ($user, $type, $note, $channel) {
            User::query()->lockForUpdate()->find($user->getKey());

            $open = DataRequest::query()->open()->where('user_id', $user->getKey())->where('request_type', $type)->first();

            if ($open) {
                return $open;
            }

            $row = new DataRequest(['request_type' => $type, 'note' => $note]);
            $row->forceFill([
                'user_id' => $user->getKey(),
                'channel' => $channel,
                'due_at' => now()->addDays(self::dueDays($type)),
            ])->save();

            Audit::record('core.security.data_request.created', $row,
                summary: __('data_requests.audit.created', ['type' => __('data_requests.options.request_type.'.$type, [], 'bn')], 'bn'),
                meta: ['due_at' => $row->due_at->toIso8601String()],
                business: false,
                actor: $user);

            return $row;
        });
    }

    /** Admin decision. Returns null when done, else the message to show. */
    public static function move(DataRequest $request, string $action, User $admin, ?string $note = null): ?string
    {
        $user = null;

        $error = DB::transaction(function () use ($request, $action, $admin, $note, &$user) {
            $row = DataRequest::query()->lockForUpdate()->find($request->getKey());

            if ($row === null || ! $row->allows($action)) {
                return __('data_requests.msg.invalid_transition');
            }

            if ($row->user_id === $admin->getKey()) {
                return __('data_requests.msg.own_request');
            }

            $before = $row->status;
            $changes = match ($action) {
                'start' => ['status' => 'in_progress', 'started_at' => now()],
                'done' => ['status' => 'done', 'done_at' => now(), 'decision_note' => $note],
                'refuse' => ['status' => 'refused', 'refused_at' => now(), 'decision_note' => $note],
            };

            $row->forceFill($changes + ['handled_by' => $admin->getKey()])->save();

            Audit::record('core.security.data_request.'.match ($action) { 'start' => 'started', 'done' => 'done', 'refuse' => 'refused' }, $row,
                summary: __('data_requests.audit.'.$action, ['type' => __('data_requests.options.request_type.'.$row->request_type, [], 'bn')], 'bn'),
                changes: ['status' => [$before, $row->status]],
                business: false,
                actor: $admin,
                actorType: 'admin');

            $user = $action === 'start' ? null : [$row->user, $row];

            return null;
        });

        if ($error === null && $user !== null && $user[0] !== null) {
            [$person, $row] = $user;
            $locale = $person->locale === 'en' ? 'en' : 'bn';
            $words = ['type' => __('data_requests.options.request_type.'.$row->request_type, [], $locale), 'note' => (string) $row->decision_note, 'reason' => (string) $row->decision_note];
            // In the app only: the plan names no SMS for these answers, and only codes and security notices are paid by HisabDali.
            $key = $row->status !== 'done' ? 'refused' : (filled($row->decision_note) ? 'done_note' : 'done');
            Notice::inApp($person, (string) __('data_requests.notice.'.$key, $words, $locale),
                ['url' => route('account.consents.index', [], false), 'dedupe' => 'data_request:'.$row->getKey()]);
        }

        return $error;
    }

    /** Days left (negative when late), for the lists. */
    public static function daysLeft(DataRequest $request): int
    {
        return (int) now('Asia/Dhaka')->startOfDay()->diffInDays($request->due_at->copy()->setTimezone('Asia/Dhaka')->startOfDay(), false);
    }

    public static function dueLabel(DataRequest $request): string
    {
        $days = self::daysLeft($request);

        return $days < 0
            ? __('data_requests.overdue', ['n' => Display::number(-$days)])
            : __('data_requests.days_left', ['n' => Display::number($days)]);
    }
}
