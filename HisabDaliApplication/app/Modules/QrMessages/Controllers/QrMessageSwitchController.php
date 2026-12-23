<?php

namespace App\Modules\QrMessages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrException;
use App\Modules\QrCodes\Support\QrSubjects;
use App\Modules\QrMessages\Support\QrMessageSwitch;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M35.04 The owner's switches: may people write from the page of one code, and of every code of a kind. Written by QrCodes. Added by hand (batch 23). */
class QrMessageSwitchController extends Controller
{
    public function code(Request $request, QrCode $code): RedirectResponse
    {
        abort_unless(in_array($code->kind, QrMessageSwitch::KINDS, true), 404);
        abort_unless(QrSubjects::maySee($code->kind), 403);
        $choice = (string) $request->validate(['messages' => ['required', 'string', 'in:usual,on,off']], [], ['messages' => __('qr_messages.switch.title')])['messages'];

        try {
            QrCodes::messages($code, $choice === 'usual' ? null : $choice === 'on');
        } catch (QrException $e) {
            return redirect()->route('panel.qr_codes.show', $code)->with('error', $e->userMessage());
        }

        return redirect()->route('panel.qr_codes.show', $code)->with('success', __('qr_messages.done.switched'));
    }

    public function usual(Request $request, string $kind): RedirectResponse
    {
        abort_unless(QrSubjects::maySee($kind), 403);
        QrCodes::usualMessages(CurrentBusiness::get(), $kind, $request->boolean('messages'), $request->boolean('all'));

        return redirect()->to(route('panel.qr_codes.usual').'#messages')->with('success', __('qr_messages.done.switched'));
    }
}
