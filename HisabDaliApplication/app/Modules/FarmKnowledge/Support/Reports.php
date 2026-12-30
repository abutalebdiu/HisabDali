<?php

namespace App\Modules\FarmKnowledge\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Models\KnowledgeReport;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/** M27.03 "Something is wrong here": written by a farmer, closed by an admin with a note. The only writer of farm_knowledge_reports. Added by hand (batch 25). */
final class Reports
{
    public static function write(KnowledgeEntry $entry, Business $business, User $user, string $text): KnowledgeReport
    {
        [$report, $new] = DB::transaction(function () use ($entry, $business, $user, $text) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['farm_knowledge.report.'.$business->getKey()]);
            $mine = KnowledgeReport::query()->where('business_id', $business->getKey());
            // The same words again are the same report (a form sent twice).
            $same = (clone $mine)->where('entry_id', $entry->getKey())->where('state', KnowledgeReport::NEW)->where('text', $text)->first();

            if ($same !== null) {
                return [$same, false];
            }

            $most = (int) KnowledgeSettings::get('reports_a_day');
            if ((clone $mine)->where('created_at', '>=', now('Asia/Dhaka')->startOfDay()->utc())->count() >= $most) {
                throw new KnowledgeException('reports_a_day', ['count' => Display::number($most)], 'text');
            }

            $report = (new KnowledgeReport)->forceFill(['entry_id' => $entry->getKey(), 'business_id' => $business->getKey(), 'user_id' => $user->getKey(), 'text' => $text, 'state' => KnowledgeReport::NEW]);
            $report->save();

            return [$report, true];
        });
        $new && KnowledgeNotices::reported($report, $entry);

        return $report;
    }

    public static function done(KnowledgeReport $report, ?string $note, User $by): void
    {
        DB::transaction(function () use ($report, $note, $by) {
            $report = KnowledgeReport::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();

            if ($report->state === KnowledgeReport::DONE) {
                return;
            }

            $report->forceFill(['state' => KnowledgeReport::DONE, 'note' => $note, 'done_by' => $by->getKey(), 'done_at' => now()])->save();
            Audit::record('platform.farm_knowledge.report_done', $report->entry, summary: __('farm_knowledge.audit.report_done', ['name' => $report->entry->name_bn], 'bn'), business: false);
        });
    }

    /** Whoever deletes the account: the words stay for the entry, without the person and the business. */
    public static function forget(string $userId): void
    {
        KnowledgeReport::query()->where('user_id', $userId)->update(['user_id' => null, 'business_id' => null]);
    }

    /** What was looked at goes after some months. */
    public static function purge(): void
    {
        \App\Support\Privacy\Retention::free(KnowledgeReport::query(), 'messages', 'business_id', ['user_id'])->where('state', KnowledgeReport::DONE)->where('done_at', '<', \App\Support\Privacy\Retention::before('messages', now()->subMonths((int) KnowledgeSettings::get('report_months'))))->delete();
    }
}
