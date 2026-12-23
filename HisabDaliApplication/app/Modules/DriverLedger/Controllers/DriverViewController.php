<?php

namespace App\Modules\DriverLedger\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DriverLedger\Models\DriverNote;
use App\Modules\DriverLedger\Requests\AnswerRequest;
use App\Modules\DriverLedger\Support\DriverLedgerException;
use App\Modules\DriverLedger\Support\DriverNotes;
use App\Modules\DriverLedger\Support\DriverViews;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Parties\Support\PartyLinkException;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M38.06 The business opens the own account for a driver, says yes to the account that agreed, or closes it; and answers his notes. Needs transport.collection.driver_view.manage. Added by hand (batch 24). */
class DriverViewController extends Controller
{
    public function open(Request $request, Driver $driver): RedirectResponse
    {
        return $this->doing($driver, fn () => DriverViews::open($driver, (string) $request->user()->getKey()), 'opened');
    }

    public function confirm(Request $request, Driver $driver): RedirectResponse
    {
        $data = $request->validate(['view' => ['required', 'uuid'], 'yes' => ['required', 'boolean']]);
        $user = (string) $request->user()->getKey();

        return $request->boolean('yes')
            ? $this->doing($driver, fn () => DriverViews::confirm($driver, $data['view'], $user), 'confirmed')
            : $this->doing($driver, fn () => DriverViews::close($driver, 'not_him', $user), 'closed');
    }

    /** The account has a new number and it is still him. */
    public function same(Request $request, Driver $driver): RedirectResponse
    {
        $data = $request->validate(['view' => ['required', 'uuid']]);

        return $this->doing($driver, fn () => DriverViews::samePerson($driver, $data['view'], (string) $request->user()->getKey()), 'same');
    }

    public function close(Request $request, Driver $driver): RedirectResponse
    {
        return $this->doing($driver, fn () => DriverViews::close($driver, 'business', (string) $request->user()->getKey()), 'closed');
    }

    public function answer(AnswerRequest $request, Driver $driver, string $note): RedirectResponse
    {
        return $this->doing($driver, fn () => DriverNotes::answer($this->note($driver, $note), (string) $request->validated('answer'), (string) $request->user()->getKey()), 'answered', '#notes');
    }

    public function closeNote(Driver $driver, string $note): RedirectResponse
    {
        return $this->doing($driver, fn () => DriverNotes::close($this->note($driver, $note), 'business'), 'note_closed', '#notes');
    }

    private function note(Driver $driver, string $id): DriverNote
    {
        return DriverNote::query()->where('driver_id', $driver->getKey())->findOrFail($id);
    }

    private function doing(Driver $driver, Closure $do, string $done, string $at = '#own'): RedirectResponse
    {
        $back = redirect()->to(route('panel.driver_ledger.show', $driver).$at);

        try {
            $do();
        } catch (DriverLedgerException|PartyLinkException $e) {
            return $back->with('error', $e->userMessage());
        }

        return $back->with('success', __('driver_ledger.done.'.$done, ['name' => $driver->displayName()]));
    }
}
