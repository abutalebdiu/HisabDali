<?php

namespace App\Modules\SmsPacks\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SmsPacks\Models\SmsSenderId;
use App\Modules\SmsPacks\Requests\SenderIdDecisionRequest;
use App\Modules\SmsPacks\Support\SenderIdFiles;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M24.12 Sender ID (masking) review, admin side (SRS §7.9, G11). Generated
 * by "php artisan hisab:crud sms_sender_ids" (SmsSenderIdController), then
 * hand-edited: no add, edit or delete; the queue by status (oldest waiting
 * first); one application with its papers; approve or reject with a
 * reason, each in one transaction with the row locked so two admins cannot
 * decide it twice; every decision audited (platform.billing.sender_id.*).
 *
 * Approval records the decision here. Registering the name with the
 * gateway (Bulk SMS BD) is done by hand outside the app until the provider
 * contract (OI-181, LEG-05).
 */
class SenderIdReviewController extends Controller
{
    public function index(Request $request): View
    {
        $tab = in_array($request->query('show'), SmsSenderId::STATUSES, true) ? $request->query('show') : SmsSenderId::PENDING;
        $search = trim((string) $request->query('q', ''));

        $applications = SmsSenderId::query()
            ->with(['business', 'applicant'])
            ->where('status', $tab)
            ->search($search)
            ->orderBy('created_at', $tab === SmsSenderId::PENDING ? 'asc' : 'desc')
            ->paginate(config('hisabdali.lists.per_page'))
            ->withQueryString();

        $counts = SmsSenderId::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('sms_packs::sms_sender_ids.index', [
            'applications' => $applications,
            'tab' => $tab,
            'search' => $search,
            'counts' => collect(SmsSenderId::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
        ]);
    }

    public function show(SmsSenderId $smsSenderId): View
    {
        $smsSenderId->load(['business', 'applicant', 'decider']);

        return view('sms_packs::sms_sender_ids.show', ['application' => $smsSenderId]);
    }

    public function approve(SenderIdDecisionRequest $request, SmsSenderId $smsSenderId): RedirectResponse
    {
        $done = $this->decide($smsSenderId, SmsSenderId::APPROVED, null, $request->user('admin')?->getKey());

        return $this->done($smsSenderId, $done, __('sms_sender_ids.msg.approved', ['id' => $smsSenderId->sender_id]));
    }

    public function reject(SenderIdDecisionRequest $request, SmsSenderId $smsSenderId): RedirectResponse
    {
        $reason = (string) $request->validated()['reject_reason'];
        $done = $this->decide($smsSenderId, SmsSenderId::REJECTED, $reason, $request->user('admin')?->getKey());

        return $this->done($smsSenderId, $done, __('sms_sender_ids.msg.rejected', ['id' => $smsSenderId->sender_id]));
    }

    /** Open one paper of the application (private disk, behind the SMS permission). */
    public function file(SmsSenderId $smsSenderId, int $index): StreamedResponse
    {
        $file = ($smsSenderId->documents ?? [])[$index] ?? null;
        abort_if($file === null || ! SenderIdFiles::disk()->exists($file['path']), 404);

        return SenderIdFiles::disk()->response($file['path'], $file['name'] ?? basename($file['path']));
    }

    private function decide(SmsSenderId $application, string $status, ?string $reason, ?string $adminId): bool
    {
        return DB::transaction(function () use ($application, $status, $reason, $adminId) {
            $row = SmsSenderId::query()->lockForUpdate()->find($application->getKey());

            if (! $row || ! $row->isPending()) {
                return false;
            }

            if ($status === SmsSenderId::APPROVED && SmsSenderId::takenByOther($row->sender_id, $row->business_id)) {
                return false;
            }

            $row->forceFill([
                'status' => $status,
                'reject_reason' => $reason,
                'decided_by' => $adminId,
                'decided_at' => now(),
            ])->save();

            Audit::record('platform.billing.sender_id.'.$status, $row,
                summary: __('sms_sender_ids.audit.'.$status, ['id' => $row->sender_id]),
                meta: array_filter(['reason' => $reason]),
                business: $row->business_id);

            return true;
        });
    }

    private function done(SmsSenderId $application, bool $done, string $message): RedirectResponse
    {
        return redirect()
            ->route('admin.sms_sender_ids.show', $application)
            ->with($done ? 'success' : 'error', $done ? $message : __('sms_sender_ids.msg.not_pending'));
    }
}
