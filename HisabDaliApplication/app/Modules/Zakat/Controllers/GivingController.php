<?php

namespace App\Modules\Zakat\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Modules\Zakat\Requests\GiveRequest;
use App\Modules\Zakat\Support\Givings;
use App\Modules\Zakat\Support\Sheets;
use App\Modules\Zakat\Support\ZakatException;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/** M13.19 Zakat given and taken back. Added by hand (batch 26). */
class GivingController extends Controller
{
    public function store(GiveRequest $request, string $sheet): RedirectResponse
    {
        $row = Sheets::find($business = CurrentBusiness::get(), $request->user(), $sheet) ?? abort(404);
        $to = route('panel.zakat.show', $row).'#give';

        try {
            $payment = Givings::give($row, $business, $request->user(), $request->values());
        } catch (Throwable $e) {
            return $this->back($e, $to, $request, 'amount');
        }

        return redirect()->to($to)->with('success', __('zakat.done.given', ['amount' => Money::show($payment->paisa())]));
    }

    public function undo(Request $request, string $sheet, string $payment): RedirectResponse
    {
        $row = Sheets::find($business = CurrentBusiness::get(), $request->user(), $sheet) ?? abort(404);
        $to = route('panel.zakat.show', $row).'#give';
        [$min, $max] = VoucherSettings::range('reason');
        $request->merge(['reason' => BanglaInput::text($request->input('reason'))]);
        $reason = $request->validate(['reason' => ['required', 'string', "min:{$min}", "max:{$max}"]], [], ['reason' => __('zakat.fields.reason')])['reason'];

        try {
            Givings::undo($row, $business, $request->user(), $payment, $reason);
        } catch (Throwable $e) {
            return $this->back($e, $to, $request, 'reason');
        }

        return redirect()->to($to)->with('success', __('zakat.done.undone'));
    }

    /** A refusal of zakat, the vouchers or the books beside the form; anything else goes on. */
    private function back(Throwable $e, string $to, Request $request, string $field): RedirectResponse
    {
        $words = $e instanceof ZakatException ? $e->userMessage() : (Vouchers::message($e) ?? throw $e);

        return redirect()->to($to)->withInput($request->except('form_key'))->withErrors([$e instanceof ZakatException && $e->field !== 'sheet' ? $e->field : $field => $words])->with('error', $words);
    }
}
