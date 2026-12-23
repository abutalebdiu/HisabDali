<?php

namespace App\Modules\QrCodes\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrPage;
use App\Modules\QrCodes\Support\QrScans;
use App\Modules\QrMessages\Support\QrMessageSwitch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * M35.02 The page behind a QR code: no sign-in, no script, no picture or
 * font to load, never in a search engine and never kept by the browser, so
 * that what the owner switches off is gone at once. Added by hand (batch 18).
 */
class QrPublicController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $code = QrCodes::byToken($token);

        if ($code === null) {
            return $this->plain('unknown', 404);
        }

        if ($why = QrPage::why($code)) {
            return $this->plain($why, 410);
        }

        $page = QrPage::of($code);

        if ($this->counts($request, $code)) {
            QrScans::add($code);
        }

        // Batch 23 (M35.04): the way to write to the owner, when they want it.
        return $this->answer(view('qr_codes::public.show', ['page' => $page, 'number' => $code->numberText(), 'write' => QrMessageSwitch::on($code) ? route('qr.write', $code->token) : null]), 200);
    }

    /** For a sticker the camera cannot read: type the number under the picture. */
    public function find(Request $request): Response|RedirectResponse
    {
        $typed = mb_substr(trim(is_string($request->query('n')) ? (string) $request->query('n') : ''), 0, 40);
        $code = $typed === '' ? null : QrCodes::byNumber($typed);

        return $code !== null ? redirect()->route('qr.show', $code->token)
            : $this->answer(view('qr_codes::public.find', ['typed' => $typed]), $typed === '' ? 200 : 404);
    }

    private function plain(string $why, int $status): Response
    {
        return $this->answer(view('qr_codes::public.plain', ['why' => $why]), $status);
    }

    private function answer(View $view, int $status): Response
    {
        return response($view, $status)->withHeaders([
            'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'same-origin',
        ]);
    }

    /** Not a browser that only loads ahead, and not the business's own people looking at their page. */
    private function counts(Request $request, QrCode $code): bool
    {
        $ahead = strtolower($request->headers->get('Sec-Purpose', '').$request->headers->get('Purpose', '').$request->headers->get('X-Moz', ''));

        return $request->isMethod('GET') && ! str_contains($ahead, 'prefetch')
            && ($request->user() === null || ! Membership::withoutGlobalScope('business')->where('business_id', $code->business_id)
                ->where('user_id', $request->user()->getKey())->where('status', Membership::ACTIVE)->exists());
    }
}
