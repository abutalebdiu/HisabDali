<?php

namespace App\Modules\ChamberSerials\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ChamberPatients\Controllers\ChamberPages;
use App\Modules\ChamberPatients\Support\PatientGate;
use App\Modules\ChamberSerials\Models\ChamberMessage;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\ChamberSerials\Support\SerialSms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M76.01 The number of a serial by SMS, by hand: first the words and what it takes, then a press. Added by hand (batch 44). */
class SerialSmsController extends Controller
{
    use ChamberPages;

    public function look(string $serial): View
    {
        $row = self::own($serial);

        return view('chamber_serials::serials.sms', ['serial' => $row, 'state' => SerialSms::state(self::business(), $row, ChamberMessage::GIVEN)]);
    }

    public function send(Request $request, string $serial): RedirectResponse
    {
        return $this->doing(function () use ($request, $serial) {
            $row = self::own($serial);
            SerialSms::send(self::business(), $row, (string) $request->user()->getKey());

            return redirect()->route('panel.chamber_serials.show', $row)->with('success', __('chamber_serials.done.sms'));
        });
    }

    /** Whose number it goes to is a matter of patient.view too. */
    private static function own(string $id): ChamberSerial
    {
        abort_unless(PatientGate::names(self::business()) || ! PatientGate::open(self::business()), 403);

        return Serials::find(self::business(), $id) ?? abort(404);
    }
}
