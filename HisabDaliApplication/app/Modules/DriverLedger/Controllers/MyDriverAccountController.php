<?php

namespace App\Modules\DriverLedger\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DailyDeposits\Support\DriverMoney;
use App\Modules\DriverLedger\Models\DriverNote;
use App\Modules\DriverLedger\Models\DriverView;
use App\Modules\DriverLedger\Requests\NoteRequest;
use App\Modules\DriverLedger\Support\DriverLedgerException;
use App\Modules\DriverLedger\Support\DriverNotes;
use App\Modules\DriverLedger\Support\DriverViews;
use App\Modules\DriverLedger\Support\OwnBook;
use App\Modules\Parties\Support\PartyLinkException;
use App\Modules\Parties\Support\PartyLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * M38.06 The driver's side (/account/driver_accounts): who asks, and the own
 * account with each business that opened it. Every step asks DriverViews
 * again whether this person may see it; anything else reads as not found.
 * He only looks and writes "does not match". Added by hand (batch 24).
 */
class MyDriverAccountController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $live = DriverViews::live($user);

        return $this->private(view('driver_ledger::site.index', DriverViews::waiting($user) + ['paused' => DriverViews::pausedFor($user)] + [
            'proved' => PartyLinks::userHash($user) !== null, 'live' => $live,
            'cards' => $live->mapWithKeys(fn (DriverView $v) => [(string) $v->getKey() => ['balance' => DriverMoney::due((string) $v->business_id, (string) $v->party_id), 'today' => OwnBook::today($v)]])->all(),
        ]));
    }

    public function show(Request $request, string $view): Response
    {
        $row = $this->find($request, $view);

        return $this->private(view('driver_ledger::site.show', ['view' => $row, 'days' => DriverNotes::days(), 'key' => DriverNotes::key()] + OwnBook::of($row)));
    }

    public function answer(Request $request, string $view): RedirectResponse
    {
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];

        try {
            DriverViews::answer($request->user(), $view, $yes);
        } catch (DriverLedgerException|PartyLinkException $e) {
            return redirect()->route('account.driver_accounts.index')->with('error', $e->userMessage());
        }

        return redirect()->route('account.driver_accounts.index')->with('status', __('driver_account.done.'.($yes ? 'agreed' : 'refused')));
    }

    public function end(Request $request, string $view): RedirectResponse
    {
        DriverViews::endByDriver($this->find($request, $view), $request->user());

        return redirect()->route('account.driver_accounts.index')->with('status', __('driver_account.done.ended'));
    }

    public function note(NoteRequest $request, string $view): RedirectResponse
    {
        $row = $this->find($request, $view);
        $to = route('account.driver_accounts.show', $row->getKey()).'#notes';

        try {
            DriverNotes::write($row, $request->user(), (string) $request->validated('day'), (string) $request->validated('body'), (string) $request->validated('form_key'));
        } catch (DriverLedgerException $e) {
            return redirect()->to($to)->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->to($to)->with('status', __('driver_account.done.noted'));
    }

    public function closeNote(Request $request, string $view, string $note): RedirectResponse
    {
        $row = $this->find($request, $view);
        DriverNotes::close(DriverNote::query()->withoutGlobalScope('business')->where('driver_view_id', $row->getKey())->where('user_id', $request->user()->getKey())->findOrFail($note), 'driver');

        return redirect()->to(route('account.driver_accounts.show', $row->getKey()).'#notes')->with('status', __('driver_account.done.note_closed'));
    }

    private function find(Request $request, string $id): DriverView
    {
        return DriverViews::find($request->user(), $id) ?? abort(404);
    }

    /** Kept by no browser on a phone that several people use. */
    private function private(View $view): Response
    {
        return response($view)->header('Cache-Control', 'no-store, private');
    }
}
