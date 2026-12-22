<?php

namespace App\Modules\AdChats\Support;

use App\Models\User;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Models\AdChatReport;
use App\Support\Audit\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** M80.06 What one side tells HisabDali about a talk, what HisabDali does with it, and the only way an admin reads one. The only writer of ad_chat_reports. Added by hand (batch 20). */
final class AdChatReports
{
    /** What this side told last, open or looked at. */
    public static function lastOf(AdChat $chat, string $side): ?AdChatReport
    {
        return AdChatReport::query()->where('ad_chat_id', $chat->getKey())->where('side', $side)->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    /** @throws AdChatException nothing_to_report, reported */
    public static function report(AdChat $chat, User $user, string $reason, ?string $note): AdChatReport
    {
        $side = $chat->sideOf($user);

        try {
            return DB::transaction(function () use ($chat, $side, $user, $reason, $note) {
                if (! $chat->messages()->where('side', '!=', $side)->exists()) {
                    throw new AdChatException('nothing_to_report', field: 'reason');
                }

                $row = new AdChatReport;
                $row->forceFill(['ad_chat_id' => $chat->getKey(), 'side' => $side, 'user_id' => $user->getKey(), 'reason' => $reason, 'note' => $note, 'state' => AdChatReport::OPEN])->save();
                Audit::record('market.ad_chat.reported', $chat, summary: __('ad_chat.audit.reported', ['number' => $chat->auditLabel()], 'bn'), meta: ['reason' => $reason], business: false);
                DB::afterCommit(fn () => AdChatNotices::reported($row));

                return $row;
            });
        } catch (UniqueConstraintViolationException) {
            throw new AdChatException('reported', field: 'reason');
        }
    }

    /** HisabDali looked at it. @throws AdChatException report_closed */
    public static function close(AdChatReport $report, string $result, string $answer, string $adminId): AdChatReport
    {
        return DB::transaction(function () use ($report, $result, $answer, $adminId) {
            $row = AdChatReport::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();

            if (! $row->isOpen()) {
                throw new AdChatException('report_closed', field: 'result');
            }

            /** @var AdChat $chat */
            $chat = $row->chat()->with('ad')->firstOrFail();
            // The one the report is about is the other side.
            $about = $chat->personOf(AdChat::other($row->side));

            match ($result) {
                'apart' => AdChatBlocks::stop($about, $chat->personOf($row->side), $adminId),
                'stopped' => AdChatBlocks::stop($about, null, $adminId),
                default => null,
            };

            $row->forceFill(['state' => AdChatReport::CLOSED, 'result' => $result, 'answer' => $answer, 'closed_by' => $adminId, 'closed_at' => now()])->save();
            Audit::record('platform.ad_chat.report_closed', $chat, summary: __('ad_chat.audit.report_closed', ['number' => $chat->auditLabel(), 'result' => __('shop_chat.results.'.$result, [], 'bn')], 'bn'),
                meta: ['reason' => $answer, 'result' => $result], business: false);
            DB::afterCommit(fn () => AdChatNotices::closed($row));

            return $row;
        });
    }

    /** A reported talk for an admin's page, with a line in the audit log for every reading; any other is a 404. */
    public static function openForAdmin(string $id): AdChat
    {
        $chat = self::findForAdmin($id);
        Audit::record('platform.ad_chat.read', $chat, summary: __('ad_chat.audit.read', ['number' => $chat->auditLabel()], 'bn'), meta: ['messages' => $chat->last_no], business: false);

        return $chat;
    }

    /** The same without a new line: a picture or a button of a page that was opened. */
    public static function findForAdmin(string $id): AdChat
    {
        return AdChat::query()->whereHas('reports')->with(['ad', 'buyer', 'poster'])->findOrFail($id);
    }
}
