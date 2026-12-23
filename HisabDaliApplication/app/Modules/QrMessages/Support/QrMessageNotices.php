<?php

namespace App\Modules\QrMessages\Support;

use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Modules\Notifications\Support\Notify;
use App\Modules\QrMessages\Models\QrMessage;
use App\Modules\QrMessages\Models\QrMessageReport;
use App\Support\Access\PlatformRoles;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M35.04 Who hears of what: the people of the business who may read these
 * messages (qr.message), and HisabDali's admins of a report. The notice says
 * what kind of message and about which record, never what was written, and
 * nothing about the sender. The sender hears nothing: they have the link.
 * Added by hand (batch 23).
 */
final class QrMessageNotices
{
    /** QrMessages calls it only when nothing was new in that talk, so ten lines are one notice. */
    public static function wrote(QrMessage $message): void
    {
        self::owner($message, $message->last_no === 1 ? $message->topic : 'more', 'm'.$message->last_no);
    }

    public static function closed(QrMessageReport $report): void
    {
        self::owner($report->message, 'report_closed', 'r'.$report->getKey());
    }

    public static function reported(QrMessageReport $report): void
    {
        $roles = PlatformRoles::rolesFor('admin.qr.stop');
        $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();

        if ($admins !== []) {
            self::send(null, $admins, 'chat.for_support', 'reported', $report->message, (string) $report->getKey(), route('admin.qr_messages.show', $report->qr_message_id, absolute: false));
        }
    }

    private static function owner(QrMessage $message, string $key, string $once): void
    {
        self::send(Business::query()->find($message->business_id), null, 'qr.message', $key, $message, $once, route('panel.qr_messages.show', $message->getKey(), absolute: false));
    }

    /** @param list<string>|null $userIds */
    private static function send(?Business $business, ?array $userIds, string $type, string $key, QrMessage $message, string $once, string $url): void
    {
        if ($business === null && $userIds === null) {
            return;
        }

        $texts = [];
        foreach (['bn', 'en'] as $locale) {
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('qr_messages.notice.'.$key.'.'.$part, ['name' => $message->subject_name, 'number' => $message->number], $locale), '{}', '()');
            }
        }

        try {
            Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr($message->getKey().':'.$once, 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('qr_messages.notice failed', ['key' => $key, 'message' => (string) $message->getKey(), 'error' => $e->getMessage()]);
        }
    }
}
