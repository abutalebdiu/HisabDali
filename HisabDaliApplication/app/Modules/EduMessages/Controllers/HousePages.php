<?php

namespace App\Modules\EduMessages\Controllers;

use App\Models\Business;
use App\Modules\EduMessages\Support\EduMessageException;
use App\Modules\EduStudents\Support\Houses;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** M73, M74 What the pages of SMS and reports share. The house comes from the route (its defaults), never from the request. Added by hand (batch 43). */
trait HousePages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    private static function house(): string
    {
        $house = (string) (request()->route()?->defaults['house'] ?? '');
        Houses::get($house);

        return $house;
    }

    /** May the reader do this in this house ("fee.view")? */
    private static function may(string $ending): bool
    {
        return Access::allows(Houses::key(self::house(), $ending));
    }

    /** An id in the address, or null. */
    private static function asked(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && Str::isUuid($value) ? strtolower($value) : null;
    }

    /** Does it, or goes back with the words of a refusal. @param Closure(): RedirectResponse $do */
    private function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (EduMessageException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }
    }
}
