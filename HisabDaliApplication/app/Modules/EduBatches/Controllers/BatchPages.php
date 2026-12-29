<?php

namespace App\Modules\EduBatches\Controllers;

use App\Models\Business;
use App\Modules\EduBatches\Support\BatchException;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\WhoseMobile;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M74.01 What Batches, Lessons, Teachers and the groups refuse comes back to the form in plain words; what they only ask comes back with a box to tick (field "same"). Added by hand (batch 43). */
trait BatchPages
{
    private static function business(): Business
    {
        return CurrentBusiness::get();
    }

    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (BatchException $e) {
            $words = in_array($e->reason, ['mobile_taken', 'mobile_other'], true) && ! WhoseMobile::told(request()->input('mobile')) ? WhoseMobile::hidden($e->ask) : $e->userMessage();
            $back = back()->withInput()->withErrors([$e->field => $words]);

            return $e->ask ? $back->with('asked', $e->reason) : $back->with('error', $words);
        } catch (EduException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }
    }

    /** A day out of the address, also in Bangla digits; $else when it is none. */
    private static function dayOf(Request $request, string $key, string $else): string
    {
        $typed = $request->query($key);
        $typed = is_string($typed) ? trim((string) BanglaInput::digits($typed)) : '';

        return preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $typed, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $typed : $else;
    }

    /** The Saturday of the week. */
    private static function saturday(string $day): string
    {
        $d = CarbonImmutable::parse($day);

        return $d->subDays(($d->dayOfWeek + 1) % 7)->toDateString();
    }
}
