<?php

namespace App\Modules\QrMessages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrPage;
use App\Modules\QrCodes\Support\QrSubjects;
use App\Modules\QrMessages\Models\QrMessageLine;
use App\Modules\QrMessages\Requests\QrReplyRequest;
use App\Modules\QrMessages\Requests\QrWriteRequest;
use App\Modules\QrMessages\Support\QrMessageException;
use App\Modules\QrMessages\Support\QrMessages;
use App\Modules\QrMessages\Support\QrMessageSwitch;
use App\Modules\QrMessages\Support\QrSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * M35.04 The side of somebody who scanned a sticker: the form, and the
 * private page with the owner's answers. As strict as the page of the code:
 * no sign-in, no script, no picture or font to load, never kept by the
 * browser, never in a search engine. Neither page says anything of the
 * business that the code's own page does not. Added by hand (batch 23).
 */
class QrWriteController extends Controller
{
    public function create(string $token): Response|RedirectResponse
    {
        $code = QrCodes::byToken($token);

        if ($code === null || ($why = QrPage::why($code)) !== null) {
            return $this->answer(view('qr_codes::public.plain', ['why' => $why ?? 'unknown']), $code === null ? 404 : 410);
        }

        return QrMessageSwitch::on($code) ? $this->answer(view('qr_messages::public.write', [
            'code' => $code, 'name' => QrSubjects::label(QrSubjects::of($code))['name'], 'topics' => QrMessageSwitch::topics($code), 'vehicle' => QrMessageSwitch::isVehicle($code),
            'link' => QrMessages::newLink(), 'signedIn' => auth('web')->check(),
        ])) : redirect()->route('qr.show', $code->token);
    }

    public function store(QrWriteRequest $request): Response|RedirectResponse
    {
        if (($code = $request->code()) === null) {
            return $this->answer(view('qr_codes::public.plain', ['why' => 'unknown']), 404);
        }

        try {
            $link = QrMessages::send($code, $request->message(), $request->photo(), QrSender::of($request));
        } catch (QrMessageException $e) {
            return redirect()->route('qr.write', $code->token)->withInput($request->except(['photo', 'link', 'website']))->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('qr.talk', $link)->with('qr_message_new', true);
    }

    public function show(string $link): Response
    {
        $message = QrMessages::byLink($link);

        if ($message === null) {
            return $this->answer(view('qr_messages::public.gone'), 404);
        }

        QrMessages::read($message, QrMessageLine::SENDER);

        return $this->answer(view('qr_messages::public.talk', [
            'message' => $message, 'lines' => $message->lines()->get(), 'link' => $link, 'new' => (bool) session('qr_message_new'),
            'may' => QrMessages::senderMay($message) && $message->code !== null && QrMessageSwitch::goesOn($message->code),
        ]));
    }

    public function reply(QrReplyRequest $request, string $link): Response|RedirectResponse
    {
        $message = QrMessages::byLink($link);

        if ($message === null) {
            return $this->answer(view('qr_messages::public.gone'), 404);
        }

        try {
            QrMessages::reply($message, $request->validated('body'), $request->photo(), QrSender::of($request));
        } catch (QrMessageException $e) {
            return redirect()->route('qr.talk', $link)->withInput($request->only('body'))->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('qr.talk', $link)->with('qr_message_sent', true);
    }

    private function answer(View $view, int $status = 200): Response
    {
        return response($view, $status)->withHeaders([
            'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'same-origin',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",
        ]);
    }
}
