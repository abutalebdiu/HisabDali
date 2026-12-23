<?php

namespace App\Modules\IdentityChecks\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityChecks\Models\IdentityCheck;
use App\Modules\IdentityChecks\Requests\IdentitySendRequest;
use App\Modules\IdentityChecks\Support\IdentityChecks;
use App\Modules\IdentityChecks\Support\IdentityException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** M80.13 A person asks for the verified mark, sees how far it is, and takes it back (/account/verify). The page never shows what was sent, only the last 4 digits. Added by hand (batch 22). */
class IdentityController extends Controller
{
    public function show(Request $request): Response
    {
        return response()->view('identity_checks::site.verify', [
            'check' => IdentityChecks::latest($request->user()), 'whyNot' => IdentityChecks::whyNot($request->user()), 'asked' => $request->query('take_back') === '1',
        ])->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function store(IdentitySendRequest $request): RedirectResponse
    {
        try {
            $check = IdentityChecks::send($request->user(), $request->details(), $request->pictures());
        } catch (IdentityException $e) {
            return redirect()->route('account.verify')->withInput($request->only(['name', 'birth_date']))->withErrors([$e->field => $e->userMessage()]);
        }

        return $check->state === IdentityCheck::REFUSED
            ? redirect()->route('account.verify')
            : redirect()->route('account.verify')->with('status', __('identity_checks.done.sent'));
    }

    public function takeBack(Request $request): RedirectResponse
    {
        try {
            IdentityChecks::takeBack($request->user());
        } catch (IdentityException $e) {
            return redirect()->route('account.verify')->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('account.verify')->with('status', __('identity_checks.done.taken_back'));
    }
}
