<?php

namespace App\Modules\RentalHandovers\Controllers;

use App\Modules\AssetCare\Support\AssetCareException;
use App\Modules\Operations\Support\OperationException;
use App\Modules\RentalHandovers\Support\HandoverException;
use App\Modules\Rentals\Support\RentalException;
use Closure;
use Illuminate\Http\RedirectResponse;

/** Does it, or goes back with the words of what was refused: here, by the booking, or by the meter of the vehicle. Added by hand (batch 24). */
trait Refuses
{
    /** Boxes of the form behind the names other modules give theirs; what has no box stands above the form. */
    private const BOXES = ['at' => 'at', 'out_at' => 'at', 'back_at' => 'at', 'on' => 'at', 'km' => 'km', 'value' => 'km', 'papers_ok' => 'papers_ok'];

    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (HandoverException|RentalException|AssetCareException|OperationException $e) {
            $field = (string) $e->field;

            return back()->withInput($this->withoutFiles())->withErrors([self::BOXES[$field] ?? (str_contains($field, '.') ? $field : 'handover') => $e instanceof OperationException ? $e->text() : $e->userMessage()]);
        }
    }

    /** @return array<string, mixed> */
    private function withoutFiles(): array
    {
        return request()->except(['photos']);
    }
}
