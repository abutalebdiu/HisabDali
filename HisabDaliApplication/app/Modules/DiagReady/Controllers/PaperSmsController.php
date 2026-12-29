<?php

namespace App\Modules\DiagReady\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ChamberPatients\Controllers\ChamberPages;
use App\Modules\ChamberPatients\Support\PatientGate;
use App\Modules\ChamberPatients\Support\PatientHouses;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagReady\Requests\ReadySettingRequest;
use App\Modules\DiagReady\Support\PaperSms;
use App\Modules\DiagReady\Support\Ready;
use App\Modules\DiagReady\Support\ReadySettings;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M77.05 "Your papers are ready" by hand: first the words and what it takes, then a press; and the rules of the SMS that go by themselves. Added by hand (batch 45). */
class PaperSmsController extends Controller
{
    use ChamberPages;

    public function look(string $bill): View
    {
        [$business, $row] = [self::business(), self::own($bill)];
        $kind = PaperSms::next($business, $row);

        return view('diag_ready::sms.look', ['bill' => $row, 'state' => PaperSms::state($business, $row, $kind), 'text' => in_array(Ready::papers($row), ['ready', 'part'], true) ? PaperSms::text($business, $row, $kind) : null]);
    }

    public function send(Request $request, string $bill): RedirectResponse
    {
        return $this->doing(function () use ($request, $bill) {
            $row = self::own($bill);
            PaperSms::send(self::business(), $row, (string) $request->user()->getKey());

            return redirect()->route('panel.diag_ready.index', ['list' => 'ready'])->with('success', __('diag_ready.done.sms', ['bill' => $row->label()]));
        });
    }

    public function settings(): View
    {
        $business = self::business();

        return view('diag_ready::sms.settings', ['settings' => ReadySettings::of($business), 'open' => PatientGate::open($business, PatientHouses::DIAGNOSTIC), 'balance' => (int) SmsWallet::balance($business)]);
    }

    public function save(ReadySettingRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            ReadySettings::save(self::business(), $request->values());

            return redirect()->route('panel.diag_ready.settings')->with('success', __('diag_ready.done.settings'));
        });
    }

    private static function own(string $id): DiagBill
    {
        $business = self::business();
        abort_unless(PaperSms::opens($business), 403);

        return Ready::find($business, $id) ?? abort(404);
    }
}
