<?php

namespace App\Modules\QrCodes\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\QrCodes\Models\QrConsent;
use App\Modules\QrCodes\Requests\QrShowRequest;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrConsents;
use App\Modules\QrCodes\Support\QrFields;
use App\Modules\QrCodes\Support\QrSubjects;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M35.02, M35.03 What the pages of each kind show unless a code has its own switches, and the owner's agreement about the farm's name. Added by hand (batch 18). */
class QrUsualController extends Controller
{
    public function edit(): View
    {
        $id = (string) CurrentBusiness::id();

        return view('qr_codes::panel.usual', [
            'kinds' => collect(QrSubjects::kinds())->mapWithKeys(fn (string $kind) => [$kind => QrFields::usual($id, $kind)])->all(),
            'mayPrivate' => Access::allows('core.qr.contact.update'),
            'consent' => QrConsents::current($id),
            'history' => QrConsent::query()->whereNotNull('withdrawn_at')->with(['giver', 'withdrawer'])->orderByDesc('withdrawn_at')->limit(5)->get(),
        ]);
    }

    public function update(QrShowRequest $request, string $kind): RedirectResponse
    {
        abort_unless(QrSubjects::maySee($kind), 403);
        $before = QrFields::usual((string) CurrentBusiness::id(), $kind);
        QrCodes::saveUsual(CurrentBusiness::get(), $kind, QrFields::fromForm($kind, $request->ticked(), $before, Access::allows('core.qr.contact.update')));

        return redirect()->route('panel.qr_codes.usual')->with('success', __('qr_codes.done.usual'));
    }

    public function agree(Request $request): RedirectResponse
    {
        $request->validate(['agree' => ['accepted']], ['agree.accepted' => __('qr_codes.errors.agree')]);
        QrConsents::give(CurrentBusiness::get(), (string) $request->user()->getKey());

        return redirect()->route('panel.qr_codes.usual')->with('success', __('qr_codes.done.agreed'));
    }

    public function withdraw(Request $request): RedirectResponse
    {
        QrConsents::withdraw(CurrentBusiness::get(), (string) $request->user()->getKey());

        return redirect()->route('panel.qr_codes.usual')->with('success', __('qr_codes.done.withdrawn'));
    }
}
