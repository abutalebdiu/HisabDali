<?php

namespace App\Modules\EduTutor\Controllers;

use App\Models\Business;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Support\BatchException;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\WhoseMobile;
use App\Modules\EduTutor\Support\Tuitions;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M75 What the pages of a tutor's places share. Added by hand (batch 44). */
trait TutorPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    private static function may(string $ending): bool
    {
        return Access::allows(Houses::key(Houses::TUTOR, $ending));
    }

    private static function own(string $id): EduBatch
    {
        return Tuitions::find(self::business(), $id);
    }

    /** Does it, or goes back to the form in plain words; what is only asked comes back with a box to tick. */
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (BatchException $e) {
            // Two places at a time: "busy", since "same" asks here whether a mobile is of the same guardian.
            return back()->withInput()->withErrors([$e->ask ? 'busy' : ($e->field === 'starts_on' && request()->has('on') ? 'on' : $e->field) => $e->userMessage(Houses::TUTOR)]);
        } catch (EduException $e) {
            $words = $e->reason === 'mobile_other' && ! WhoseMobile::told(request()->input('guardian_mobile')) ? WhoseMobile::hidden() : $e->userMessage(Houses::TUTOR);

            return back()->withInput()->withErrors([$e->field => $words])->with('ask', ['mobile_other' => 'same', 'same_name' => 'again'][$e->reason] ?? null);
        }
    }
}
