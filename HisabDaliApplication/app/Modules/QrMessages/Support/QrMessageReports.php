<?php

namespace App\Modules\QrMessages\Support;

use App\Modules\QrMessages\Models\QrMessage;
use App\Modules\QrMessages\Models\QrMessageBlock;
use App\Modules\QrMessages\Models\QrMessageReport;
use App\Support\Audit\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** M35.04 What a business tells HisabDali about a message, what HisabDali does with it, and the only way an admin reads one. The only writer of qr_message_reports. Added by hand (batch 23). */
final class QrMessageReports
{
    /** What the business told last, open or looked at. */
    public static function lastOf(QrMessage $message): ?QrMessageReport
    {
        return $message->reports()->first();
    }

    /** @throws QrMessageException reported */
    public static function report(QrMessage $message, string $userId, string $reason, ?string $note): QrMessageReport
    {
        try {
            return DB::transaction(function () use ($message, $userId, $reason, $note) {
                $row = new QrMessageReport;
                $row->forceFill(['qr_message_id' => $message->getKey(), 'business_id' => $message->business_id, 'user_id' => $userId, 'reason' => $reason, 'note' => $note])->save();
                Audit::record('core.qr.message.reported', $message, summary: __('qr_messages.audit.reported', ['number' => $message->number], 'bn'), meta: ['reason' => $reason], business: (string) $message->business_id);
                DB::afterCommit(fn () => QrMessageNotices::reported($row));

                return $row;
            });
        } catch (UniqueConstraintViolationException) {
            throw new QrMessageException('reported', field: 'reason');
        }
    }

    /** HisabDali looked at it. @throws QrMessageException report_closed */
    public static function close(QrMessageReport $report, string $result, string $answer, string $adminId): QrMessageReport
    {
        return DB::transaction(function () use ($report, $result, $answer, $adminId) {
            // The message first, then its report: the same order as everywhere.
            $message = QrMessage::withoutGlobalScope('business')->whereKey($report->qr_message_id)->lockForUpdate()->firstOrFail();
            $row = QrMessageReport::withoutGlobalScope('business')->whereKey($report->getKey())->lockForUpdate()->firstOrFail();

            if (! $row->isOpen()) {
                throw new QrMessageException('report_closed', field: 'result');
            }

            if ($result === 'stopped') {
                QrMessageBlocks::put($message, true, $adminId);
                QrMessages::shut($message, null);
            }

            $row->forceFill(['state' => QrMessageReport::CLOSED, 'result' => $result, 'answer' => $answer, 'closed_by' => $adminId, 'closed_at' => now()])->save();
            // Not in the business's log: it would say what HisabDali knows of the sender.
            Audit::record('platform.qr_message.report_closed', $message, summary: __('qr_messages.audit.report_closed', ['number' => $message->number, 'result' => __('qr_messages.results.'.$result, [], 'bn')], 'bn'),
                meta: ['reason' => $answer, 'result' => $result], business: false);
            DB::afterCommit(fn () => QrMessageNotices::closed($row));

            return $row;
        });
    }

    /** HisabDali lets this sender write again. */
    public static function letAgain(QrMessageBlock $block): void
    {
        DB::transaction(function () use ($block) {
            if (QrMessageBlock::query()->whereKey($block->getKey())->whereNull('business_id')->delete() > 0) {
                Audit::record('platform.qr_message.let_again', $block, summary: __('qr_messages.audit.let_again', ['number' => $block->auditLabel()], 'bn'), business: false);
            }
        });
    }

    /** A reported message for an admin's page, with a line in the audit log for every reading; any other is a 404. */
    public static function openForAdmin(string $id): QrMessage
    {
        $message = self::findForAdmin($id);
        Audit::record('platform.qr_message.read', $message, summary: __('qr_messages.audit.read', ['number' => $message->number], 'bn'), meta: ['lines' => $message->last_no], business: false);

        return $message;
    }

    /** The same without a new line: a picture or a button of a page that was opened. */
    public static function findForAdmin(string $id): QrMessage
    {
        return QrMessage::withoutGlobalScope('business')->whereHas('reports')->with(['business', 'code', 'person'])->findOrFail($id);
    }
}
