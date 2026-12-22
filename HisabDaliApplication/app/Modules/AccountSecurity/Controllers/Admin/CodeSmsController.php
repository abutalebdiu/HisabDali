<?php

namespace App\Modules\AccountSecurity\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\AccountSecurity\Models\OtpRequest;
use App\Modules\AccountSecurity\Requests\CodeLimitsRequest;
use App\Modules\AccountSecurity\Support\CodeSettings;
use App\Modules\AccountSecurity\Support\CodeSms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** M01.01 Codes by SMS for the admin (/admin/code_sms): can the server send, what went, the limits. Never a code. Added by hand (batch 19). */
class CodeSmsController extends Controller
{
    public function index(): View
    {
        $month = OtpRequest::query()->where('created_at', '>=', Carbon::now('Asia/Dhaka')->startOfMonth()->utc())
            ->toBase()->selectRaw('kind, state, count(*) as n, coalesce(sum(segments), 0) as parts')->groupBy('kind', 'state')->get();

        return view('account_security::admin_codes.index', [
            'mode' => CodeSms::mode(), 'today' => CodeSms::today(), 'limits' => CodeSettings::all(), 'month' => $month,
            'rows' => OtpRequest::query()->orderByDesc('created_at')->orderByDesc('id')->paginate((int) config('hisabdali.account_security.code_sms_per_page', 25)),
        ]);
    }

    public function update(CodeLimitsRequest $request): RedirectResponse
    {
        CodeSettings::save($request->safe()->only(array_keys(CodeSettings::RANGES)), (string) $request->validated('change_reason'));

        return redirect()->route('admin.code_sms.index')->with('success', __('code_sms.saved'));
    }
}
