<?php

namespace App\Modules\BrickSeasons\Controllers;

use App\Models\Business;
use App\Modules\BrickSeasons\Support\BrickException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Support\WageException;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M72 What a service of the kiln refuses comes back to the form in plain words. Added by hand (batch 42). */
trait KilnPages
{
    private static function business(): Business
    {
        return CurrentBusiness::get();
    }

    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (BrickException|WageException $e) {
            return back()->withInput(request()->except('photo'))->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput(request()->except('photo'))->withErrors(['form' => $message])->with('error', $message);
        }
    }

    private function reason(Request $request): ?string
    {
        return $request->validate(['reason' => ['nullable', ...FieldRules::shortText(300)]], [], ['reason' => __('brick_seasons.fields.reason')])['reason'] ?? null;
    }
}
