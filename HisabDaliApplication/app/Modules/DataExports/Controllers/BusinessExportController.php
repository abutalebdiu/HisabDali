<?php

namespace App\Modules\DataExports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\DataExports\Models\DataExport;
use App\Modules\DataExports\Requests\BusinessExportRequest;
use App\Modules\DataExports\Support\DataExports;
use App\Modules\DataExports\Support\ExportException;
use App\Modules\DataExports\Support\ExportSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M26.07 "ব্যবসার সব তথ্য" for the Owner (PG-W21 → এক্সপোর্ট, here
 * /panel/data-exports). Written by hand.
 *
 * Who: the key core.security.business_data.export (owner only) AND the
 * business's owner_id is this person; anyone else gets 403 with
 * MSG-M26.07-14 (checked here rather than by the route middleware, so the
 * message shows; AC-M26.07-02). Steps: Excel or complete ZIP, photos switch
 * with the size estimate (MSG-M26.07-13), "কোড পাঠান" to the Owner's own
 * number (purpose data_export, MSG-M26.07-16), the code, "তৈরি করুন". An
 * open export is returned without using the code (FR-M26.07-05). Works
 * while the business is suspended or limited (FR-M26.07-04; see the batch
 * report for the OpenBusiness exemption).
 */
class BusinessExportController extends Controller
{
    public function index(Request $request): View
    {
        $business = $this->guard($request);
        $user = $request->user();

        return view('data_exports::business_exports.index', [
            'business' => $business,
            'exports' => DataExports::recent($user, 'business', $business),
            'open' => DataExports::openFor($user, 'business', $business),
            'estimate' => DataExports::size(DataExports::estimateBytes($business)),
            'mobile' => Mobile::masked($user->mobile),
            'codeWaiting' => Otp::waiting((string) ExportSettings::get('otp_purpose'), $user->mobile),
        ]);
    }

    public function code(Request $request): RedirectResponse
    {
        $this->guard($request);
        $user = $request->user();

        if ($error = Otp::send((string) ExportSettings::get('otp_purpose'), (string) $user->mobile, $request->ip())) {
            return back()->with('error', $error);
        }

        return back()->with('success', __('data_exports.msg.code_sent', ['mobile' => Mobile::masked($user->mobile)]));
    }

    public function store(BusinessExportRequest $request): RedirectResponse
    {
        $business = $this->guard($request);
        $user = $request->user();
        $code = (string) $request->input('verification_token');

        try {
            [, $replayed] = DataExports::request($user, 'business', $business, [
                'format' => (string) $request->input('format'),
                'include_attachments' => $request->boolean('include_attachments'),
                'language' => (string) $request->input('language'),
            ], 'web', fn () => Otp::verify((string) ExportSettings::get('otp_purpose'), $user->mobile, $code));
        } catch (ExportException $e) {
            if ($e->field !== null) {
                return back()->withInput($request->except('verification_token'))->withErrors([$e->field => $e->getMessage()]);
            }

            return MyDataController::refuse($e, back());
        }

        return redirect()->route('panel.data_exports.index')
            ->with('success', __($replayed ? 'data_exports.msg.already_running' : 'data_exports.msg.queued'));
    }

    public function link(Request $request, DataExport $export): RedirectResponse
    {
        $this->guard($request);

        try {
            $link = DataExports::link($export, $request->user(), max(1, (int) $request->input('part', 1)));
        } catch (ExportException $e) {
            return MyDataController::refuse($e, back());
        }

        return redirect()->away($link['url']);
    }

    public function cancel(Request $request, DataExport $export): RedirectResponse
    {
        $this->guard($request);

        try {
            $status = DataExports::cancelByUser($export, $request->user());
        } catch (ExportException $e) {
            return MyDataController::refuse($e, back());
        }

        return back()->with('success', __($status === 'cancelled' ? 'data_exports.msg.cancelled' : 'data_exports.msg.file_removed'));
    }

    /** Owner of the open business with the owner-only key, else 403 with MSG-M26.07-14. */
    private function guard(Request $request): \App\Models\Business
    {
        $business = CurrentBusiness::get();

        abort_unless($business !== null
            && Access::allows('core.security.business_data.export')
            && CurrentBusiness::membership()?->isOwner()
            && DataExports::isOwner($request->user(), $business), 403, __('data_exports.msg.owner_only'));

        return $business;
    }
}
