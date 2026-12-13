<?php

namespace App\Modules\SmsPacks\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SmsPacks\Models\SmsSenderId;
use App\Modules\SmsPacks\Requests\SenderIdRequest;
use App\Modules\SmsPacks\Support\SenderIdFiles;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M24.12 Sender ID application, business panel side (SRS §7.9, G11).
 * Added by hand (the generator makes the admin side only).
 *
 * The owner sees the business's applications with their status and the
 * reason of a rejection, and applies for a new name with 1 to 5 papers
 * while there is no pending or approved one. Files are kept first; the row
 * is saved in a transaction; if the row fails the files are removed again.
 */
class SenderIdController extends Controller
{
    public function index(): View
    {
        $businessId = (string) CurrentBusiness::id();

        $applications = SmsSenderId::query()
            ->where('business_id', $businessId)
            ->orderByDesc('created_at')
            ->get();

        return view('sms_packs::sender_ids.index', [
            'applications' => $applications,
            'open' => SmsSenderId::openFor($businessId),
        ]);
    }

    public function store(SenderIdRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $id = (string) Str::uuid7();
        $files = SenderIdFiles::store(array_values((array) $request->file('documents')), $business->getKey(), $id);

        try {
            DB::transaction(function () use ($request, $business, $id, $files) {
                $application = new SmsSenderId(['sender_id' => $request->validated()['sender_id']]);
                $application->forceFill([
                    'id' => $id,
                    'business_id' => $business->getKey(),
                    'documents' => $files,
                    'applied_by' => $request->user()?->getKey(),
                    'status' => SmsSenderId::PENDING,
                ])->save();

                Audit::record('platform.billing.sender_id.applied', $application,
                    summary: __('sms_sender_ids.audit.applied', ['id' => $application->sender_id]),
                    meta: ['files' => count($files)], business: $business);
            });
        } catch (\Throwable $e) {
            SenderIdFiles::remove($files);

            throw $e;
        }

        return redirect()
            ->route('panel.sms_sender_ids.index')
            ->with('success', __('sms_sender_ids.msg.applied'));
    }
}
