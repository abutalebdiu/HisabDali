<?php

namespace App\Modules\MosquePublic\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MosquePublic\Support\DonorList;
use App\Modules\MosquePublic\Support\PublicPage;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrPage;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * M48.06 The accounts of a mosque for everybody: no sign-in, nothing to
 * load, never in a search engine and never kept by the browser, so that a
 * donor who takes the consent back is unnamed at once. Added by hand (batch
 * 30).
 */
class PublicAccountsController extends Controller
{
    public function show(string $token, ?string $month = null): Response
    {
        $code = QrCodes::byToken($token);

        if ($code === null || ($why = QrPage::why($code)) !== null) {
            return $this->answer(view('qr_codes::public.plain', ['why' => $code === null ? 'unknown' : $why]), $code === null ? 404 : 410);
        }

        $mosque = PublicPage::mosque($code);
        $months = $mosque === null ? collect() : PublicPage::months($mosque);
        // Only the months on the list, also when somebody types an address.
        $pick = $month === null ? $months->first() : $months->first(fn ($row) => $row->ym() === $month);
        $account = $pick === null ? null : PublicPage::find($mosque, $pick->ym());

        if ($account === null) {
            return $this->answer(view('mosque_public::public.none', ['token' => $code->token, 'more' => $months->isNotEmpty()]), 404);
        }

        return $this->answer(view('mosque_public::public.show', ['mosque' => $mosque, 'token' => $code->token, 'number' => $code->numberText(), 'account' => $account, 'months' => $months, 'list' => DonorList::show($account)]), 200);
    }

    private function answer(View $view, int $status): Response
    {
        return response($view, $status)->withHeaders([
            'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'same-origin',
        ]);
    }
}
