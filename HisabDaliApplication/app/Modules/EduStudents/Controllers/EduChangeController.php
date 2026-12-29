<?php

namespace App\Modules\EduStudents\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EduStudents\Models\EduConsent;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Requests\EduStudentRequest;
use App\Modules\EduStudents\Support\Consents;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Students;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M73.01, M74.02 What happens to a student: another class or batch, leaving, coming back, another guardian, consents, the name taken off. Each a page with one form. Added by hand (batch 43). */
class EduChangeController extends Controller
{
    use EduPages;

    public function move(string $student): View|RedirectResponse
    {
        $student = self::own($student);

        return $student->current->isEmpty() ? redirect()->to(self::to('show', $student)) : $this->form('move', $student, $this->places());
    }

    public function moveSave(EduStudentRequest $request, string $student): RedirectResponse
    {
        return $this->doing(function () use ($request, $student) {
            $f = $request->facts();

            return self::done(Students::move(self::own($student), $f['from'], $f['group'], $f['day'], $f['roll'], $f['year'], self::by(), $f['over']), 'moved');
        });
    }

    public function join(string $student): View|RedirectResponse
    {
        $student = self::own($student);

        return $student->isHere() ? $this->form('join', $student, $this->places()) : redirect()->to(self::to('show', $student));
    }

    public function joinSave(EduStudentRequest $request, string $student): RedirectResponse
    {
        return $this->doing(function () use ($request, $student) {
            $f = $request->facts();

            return self::done(Students::join(self::own($student), $f['group'], $f['day'], $f['roll'], self::by(), $f['over']), 'joined');
        });
    }

    public function partSave(EduStudentRequest $request, string $student): RedirectResponse
    {
        return $this->doing(fn () => self::done(Students::part(self::own($student), (string) $request->validated('group'), (string) $request->validated('day'), self::by()), 'parted'));
    }

    public function leave(string $student): View|RedirectResponse
    {
        $student = self::own($student);

        return $student->isHere() ? $this->form('leave', $student, ['owed' => $this->owed($student), 'months' => EduSettings::of(self::business())['wipe_months']]) : redirect()->to(self::to('show', $student));
    }

    public function leaveSave(EduStudentRequest $request, string $student): RedirectResponse
    {
        return $this->doing(fn () => self::done(Students::leave(self::own($student), (string) $request->validated('day'), (string) $request->validated('why'), self::by()), 'left'));
    }

    public function back(string $student): View|RedirectResponse
    {
        $student = self::own($student);

        return $student->isHere() || $student->wiped_at !== null ? redirect()->to(self::to('show', $student)) : $this->form('back', $student, $this->places() + ['refused' => ! $this->yes($student)]);
    }

    public function backSave(EduStudentRequest $request, string $student): RedirectResponse
    {
        return $this->doing(function () use ($request, $student) {
            $f = $request->facts();

            return self::done(Students::back(self::own($student), self::by(), $f['how'] === 'anew' ? $f : ['consent' => $f['consent']]), 'back');
        });
    }

    public function guardian(string $student): View|RedirectResponse
    {
        $student = self::own($student);

        return $student->wiped_at !== null ? redirect()->to(self::to('show', $student)) : $this->form('guardian', $student);
    }

    public function guardianSave(EduStudentRequest $request, string $student): RedirectResponse
    {
        return $this->doing(fn () => self::done(Students::guardianChange(self::own($student), $request->facts(), self::by()), 'guardian'));
    }

    public function consents(string $student): View
    {
        $student = self::own($student);
        $id = (string) $student->getKey();

        return $this->form('consents', $student, ['now' => Consents::now(self::business(), self::house(), [$id])[$id] ?? [], 'rows' => Consents::of($student), 'owed' => $this->owed($student)]);
    }

    public function consentsSave(EduStudentRequest $request, string $student): RedirectResponse
    {
        return $this->doing(function () use ($request, $student) {
            $v = $request->validated();
            $row = self::own($student);

            if ((bool) $v['given']) {
                $row->wiped_at === null || abort(404);
                Consents::take($row, $v['kind'], $v['how'], $v['day'], self::by());

                return redirect()->to(self::to('consents', $row))->with('success', __('edu_students.done.consent_given'));
            }

            $row = Students::refuse($row, $v['kind'], $v['how'], $v['day'], self::by());

            return $v['kind'] === EduConsent::SMS ? redirect()->to(self::to('consents', $row))->with('success', __('edu_students.done.sms_back')) : self::done($row, $row->wiped_at !== null ? 'data_back' : 'data_back_owed');
        });
    }

    public function wipe(string $student): View|RedirectResponse
    {
        $student = self::own($student);

        return $student->isHere() || $student->wiped_at !== null ? redirect()->to(self::to('show', $student)) : $this->form('wipe', $student, ['owes' => Students::owed(self::business(), self::house(), [(string) $student->getKey()])[(string) $student->getKey()] > 0]);
    }

    public function wipeSave(EduStudentRequest $request, string $student): RedirectResponse
    {
        return $this->doing(fn () => self::done(Students::wipe(self::own($student), (string) $request->validated('why'), self::by()), 'wiped'));
    }

    /** @param array<string, mixed> $data */
    private function form(string $page, EduStudent $student, array $data = []): View
    {
        return self::page('steps.'.$page, $data + ['student' => $student, 'today' => EduSettings::today()]);
    }

    /** @return array<string, mixed> */
    private function places(): array
    {
        return ['groups' => Groups::open(self::business(), self::house()), 'sizes' => Groups::sizes(self::business(), self::house())];
    }

    /** What is owed, only for who may see fees; else null. */
    private function owed(EduStudent $student): ?int
    {
        return self::may('fee.view') ? Students::owed(self::business(), self::house(), [(string) $student->getKey()])[(string) $student->getKey()] : null;
    }

    private function yes(EduStudent $student): bool
    {
        $id = (string) $student->getKey();

        return (Consents::now(self::business(), self::house(), [$id])[$id][EduConsent::DATA] ?? null)?->given === true;
    }

    private static function by(): string
    {
        return (string) request()->user()->getKey();
    }
}
