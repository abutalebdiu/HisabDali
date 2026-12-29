<?php

namespace App\Modules\EduStudents\Controllers;

use App\Models\Business;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Modules\EduStudents\Support\WhoseMobile;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** What the pages of students share. The house comes from the route (its defaults), never from the request. Added by hand (batch 43). */
trait EduPages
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

    /** panel.school_students.<page> or panel.coaching_students.<page> */
    private static function to(string $page, mixed $with = []): string
    {
        return Houses::route(self::house(), 'students.'.$page, $with);
    }

    private static function may(string $ending): bool
    {
        return Access::allows(Houses::key(self::house(), $ending));
    }

    /** A page with what every one needs: $house, $to (page name => address), $w (words, also those of the house), $manage, $admits (may write a new student; a tutor's form is that of a place with its fee, so it needs that key too). @param array<string, mixed> $data */
    private static function page(string $view, array $data = []): View
    {
        return view('edu_students::'.$view, $data + ['house' => self::house(), 'to' => self::to(...), 'w' => fn (string $k, array $v = []) => Houses::say(self::house(), $k, $v), 'manage' => self::may('student.manage'), 'admits' => self::may('student.manage') && (self::house() !== Houses::TUTOR || self::may('fee.manage')), 'school' => self::house() === Houses::SCHOOL]);
    }

    /** A student of this business and this house, or 404. No route model binding: the id is not enough. */
    private static function own(string $id): EduStudent
    {
        return Students::find(self::business(), self::house(), $id) ?? abort(404);
    }

    /** Does it, or goes back to the form with the words of a refusal; "ask" tells the form which question to put. @param Closure(): mixed $do */
    private function doing(Closure $do): mixed
    {
        try {
            return $do();
        } catch (EduException $e) {
            $words = $e->reason === 'mobile_other' && ! WhoseMobile::told(request()->input('guardian_mobile')) ? WhoseMobile::hidden() : $e->userMessage(self::house());

            return back()->withInput()->withErrors([$e->field => $words])->with('ask', ['mobile_other' => 'same', 'same_name' => 'again', 'full' => 'over'][$e->reason] ?? null);
        }
    }

    private static function done(EduStudent $student, string $what): RedirectResponse
    {
        return redirect()->to(self::to('show', $student))->with('success', __('edu_students.done.'.$what));
    }

    /** An id in the address, or null. */
    private static function asked(Request $request, string $key): ?string
    {
        return is_string($request->query($key)) && Str::isUuid($request->query($key)) ? strtolower((string) $request->query($key)) : null;
    }
}
