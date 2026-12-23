<?php

namespace App\Modules\ServiceChanges\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceChanges\Requests\MoveRequest;
use App\Modules\ServiceChanges\Support\Moves;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M81.08 The buyer changes the time of a booking, or answers the provider that asked for another one. Only for the own booking (404 for others). Added by hand (batch 23). */
class BuyerMoveController extends Controller
{
    public function ask(MoveRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, fn (User $user) => Moves::ask($user, $number, ...$request->time())->state === ServiceBooking::REQUESTED ? 'moved' : 'asked');
    }

    /** @param string $what agree, refuse or take_back */
    public function answer(Request $request, string $number, string $move, string $what): RedirectResponse
    {
        return $this->act($request, $number, function (User $user) use ($number, $move, $what) {
            match ($what) {
                'agree' => Moves::agree($user, $number, $move),
                'refuse' => Moves::refuse($user, $number, $move),
                default => Moves::takeBack($user, $number, $move),
            };

            return $what;
        });
    }

    /** @param callable(User): string $do */
    private function act(Request $request, string $number, callable $do): RedirectResponse
    {
        $back = redirect()->route('services.booking', $number);

        try {
            $done = $do($request->user());
        } catch (BookingException $e) {
            return $back->withErrors([$e->field => $e->userMessage()]);
        }

        return $back->with('status', __('service_changes.done.'.$done));
    }
}
