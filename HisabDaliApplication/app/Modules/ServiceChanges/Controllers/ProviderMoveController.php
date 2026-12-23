<?php

namespace App\Modules\ServiceChanges\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceChanges\Requests\OfferTimeRequest;
use App\Modules\ServiceChanges\Support\Moves;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M81.08 The provider answers a buyer that asked for another time, or asks for one itself. Only bookings the open business was asked for. Added by hand (batch 23). */
class ProviderMoveController extends Controller
{
    public function offer(OfferTimeRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'offered', fn (string $id, User $user) => Moves::propose($id, $number, $user, (string) $request->validated('day'), (string) $request->validated('slot'), (string) $request->validated('why')));
    }

    /** @param string $what agree, refuse or take_back */
    public function answer(Request $request, string $number, string $move, string $what): RedirectResponse
    {
        return $this->act($request, $number, 'panel_'.$what, fn (string $id, User $user) => match ($what) {
            'agree' => Moves::agree($user, $number, $move, $id),
            'refuse' => Moves::refuse($user, $number, $move, $id),
            default => Moves::takeBack($user, $number, $move, $id),
        });
    }

    /** @param callable(string, User): mixed $do */
    private function act(Request $request, string $number, string $done, callable $do): RedirectResponse
    {
        $back = redirect()->route('panel.service_bookings.show', $number);

        try {
            $do((string) CurrentBusiness::get()->getKey(), $request->user());
        } catch (BookingException $e) {
            return $back->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $back->with('success', __('service_changes.done.'.$done));
    }
}
