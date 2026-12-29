<?php

namespace App\Modules\EduStudents\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EduStudents\Models\EduGroup;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\ClassUp;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\ManyStudents;
use App\Modules\EduStudents\Support\StudentList;
use App\Modules\EduStudents\Support\Students;
use App\Modules\EduStudents\Support\Wiping;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M73.01, M74.02 Many students at once: a pasted list, a class going up, the list on paper and in Excel, the paper of the consent, and names that are taken off. Added by hand (batch 43). */
class EduListController extends Controller
{
    use EduPages;

    // ------------------------------------------------------------------ paper

    public function paper(Request $request): View|Response
    {
        [$business, $house] = [self::business(), self::house()];
        $group = $request->filled('group') ? (Groups::find($business, $house, self::asked($request, 'group')) ?? abort(404)) : null;
        $mobiles = $request->boolean('mobiles');

        if ($request->query('export') === 'xlsx') {
            abort_unless(Access::allows('core.report.report.export'), 403);

            return StudentList::excel($business, $request->user(), $house, $group, $mobiles);
        }

        $rows = StudentList::rows($business, $house, $group, $mobiles);
        $mobiles && StudentList::left($business, $house, 'printed', true, count($rows));

        return self::page('print.list', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: 'a4'), 'title' => $group === null ? Houses::say($house, 'edu_students.title') : $group->spoken(), 'docNumber' => '', 'docDate' => now('Asia/Dhaka')->format('d-m-Y'),
            'rows' => $rows, 'columns' => StudentList::columns($group, $mobiles), 'back' => $group !== null && $house === Houses::SCHOOL ? route('panel.school_classes.show', $group) : self::to('index', $group === null ? [] : ['group' => $group->getKey()])]);
    }

    /** The paper of the consent: for one student, for everybody of a class, or empty. */
    public function consent(Request $request): View
    {
        [$business, $house] = [self::business(), self::house()];
        $students = collect();
        $back = self::to('index');

        if ($request->filled('student')) {
            $students = collect([self::own((string) self::asked($request, 'student'))]);
            $back = self::to('consents', $students[0]);
        } elseif ($request->filled('group')) {
            $group = Groups::find($business, $house, self::asked($request, 'group')) ?? abort(404);
            $students = Students::inGroup($business, $house, (string) $group->getKey())->map(fn ($e) => $e->student);
        }

        $layout = PrintLayout::for($business, 'invoice', paper: 'a4');

        return self::page('print.consent', ['layout' => $layout, 'title' => __('edu_students.consent.title', [], $layout['language']), 'docNumber' => '', 'docDate' => '', 'students' => $students->reject(fn (EduStudent $s) => $s->wiped_at !== null)->values(), 'back' => $back, 'months' => EduSettings::of($business)['wipe_months']]);
    }

    // ------------------------------------------------------------------ a pasted list

    public function many(Request $request): View
    {
        return self::page('many', $this->manyPage(['group' => old('group', self::asked($request, 'group')), 'text' => (string) (is_string($t = old('people', session('left', ''))) ? $t : '')]));
    }

    /** First look, then save: the button "save" sends the same text again. */
    public function storeMany(Request $request): View|RedirectResponse
    {
        $request->merge(['year' => BanglaInput::digits((string) (is_scalar($request->input('year')) ? $request->input('year') : '')), 'on' => BanglaInput::digits($request->input('on'))]);
        $school = self::house() === Houses::SCHOOL;
        $v = $request->validate([
            'people' => ['required', 'string', 'max:40000'], 'group' => ['required', 'uuid'], 'year' => $school ? ['nullable', ...FieldRules::count(2000, 2100)] : ['exclude'], 'on' => ['required', ...FieldRules::planDate()],
            'relation' => ['required', Rule::in(['father', 'mother', 'guardian'])], 'papers' => ['accepted'], 'sms' => ['nullable', 'boolean'], 'over' => ['nullable', 'boolean'], 'form_key' => ['required', 'uuid'],
        ], ['papers.accepted' => __('edu_students.errors.papers')], (array) __('edu_students.fields'));

        return $this->doing(function () use ($request, $v, $school) {
            $group = Groups::find(self::business(), self::house(), $v['group']) ?? throw new EduException('group', [], 'group');
            $year = $school ? (int) (($v['year'] ?? null) ?: substr($v['on'], 0, 4)) : null;

            if (! $request->has('save')) {
                return self::page('many', $this->manyPage(['rows' => ManyStudents::read(self::business(), $group, $year, $v['people']), 'group' => $v['group'], 'text' => $v['people'], 'given' => $v, 'key' => $v['form_key']]));
            }

            ['added' => $n, 'left' => $left] = ManyStudents::save(self::business(), $group, $year, $v['people'], $v['relation'], $v['on'], (bool) ($v['sms'] ?? false), (bool) ($v['over'] ?? false), $v['form_key'], (string) $request->user()->getKey());
            $said = __('edu_students.done.many', ['n' => EduSettings::num($n)]);

            return $left === '' ? redirect()->to(self::to('index', ['group' => $v['group']]))->with('success', $said) : redirect()->to(self::to('many', ['group' => $v['group']]))->with('success', $said.' '.__('edu_students.done.some_left'))->with('left', $left);
        });
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function manyPage(array $data): array
    {
        return $data + ['rows' => null, 'given' => [], 'key' => (string) Str::uuid(), 'groups' => Groups::options(self::business(), self::house()), 'today' => EduSettings::today()];
    }

    // ------------------------------------------------------------------ a class goes up

    public function up(Request $request): View
    {
        $business = self::business();
        $from = Groups::find($business, Houses::SCHOOL, self::asked($request, 'from'));
        $year = (int) $request->query('year');

        if ($from === null || $year < 2000) {
            return self::page('up', ['from' => null, 'classes' => ClassUp::classes($business), 'today' => EduSettings::today()]);
        }

        $next = ClassUp::next($business, $from);

        return self::page('up', ['from' => $from, 'year' => $year, 'plan' => ClassUp::plan($business, $from, $year, $next, $year + 1, [], []), 'next' => $next, 'groups' => Groups::options($business, Houses::SCHOOL), 'look' => false, 'today' => EduSettings::today(),
            'given' => ['to' => $next === null ? ClassUp::FINISHED : (string) $next->getKey(), 'new_year' => $year + 1, 'day' => EduSettings::today()]]);
    }

    /** First look, then the button "save" sends the same again. */
    public function saveUp(Request $request): View|RedirectResponse
    {
        $request->merge(['new_year' => BanglaInput::digits((string) (is_scalar($request->input('new_year')) ? $request->input('new_year') : '')), 'day' => BanglaInput::digits($request->input('day'))]);
        $v = $request->validate([
            'from' => ['required', 'uuid'], 'year' => ['required', 'integer', 'between:2000,2100'], 'to' => ['required', 'string', 'max:36'], 'new_year' => ['required', ...FieldRules::count(2000, 2100)], 'day' => ['required', ...FieldRules::businessDate()],
            'what' => ['nullable', 'array'], 'what.*' => ['string', Rule::in([ClassUp::UP, ClassUp::STAY, ClassUp::FINISHED, ClassUp::SKIP])], 'rolls' => ['nullable', 'array'], 'rolls.*' => ['nullable', 'string', 'max:10'], 'over' => ['nullable', 'boolean'],
        ], [], ['to' => __('edu_students.fields.up_to'), 'day' => __('edu_students.fields.from_day'), 'rolls.*' => __('edu_students.fields.roll_new')] + (array) __('edu_students.fields'));

        $business = self::business();
        $from = Groups::find($business, Houses::SCHOOL, $v['from']) ?? abort(404);
        $to = $v['to'] === ClassUp::FINISHED ? null : (Groups::find($business, Houses::SCHOOL, $v['to']) ?? abort(404));
        [$what, $rolls] = [(array) ($v['what'] ?? []), (array) ($v['rolls'] ?? [])];
        $page = fn (bool $look) => self::page('up', ['from' => $from, 'year' => (int) $v['year'], 'plan' => ClassUp::plan($business, $from, (int) $v['year'], $to, (int) $v['new_year'], $what, $rolls), 'next' => $to, 'groups' => Groups::options($business, Houses::SCHOOL), 'look' => $look, 'today' => EduSettings::today(), 'given' => $v]);

        try {
            $to !== null && $to->is($from) && throw new EduException('same_place', [], 'to');
            (int) $v['new_year'] > (int) $v['year'] || throw new EduException('up_year', [], 'new_year');

            if (! $request->has('save')) {
                return $page(true);
            }

            $n = ClassUp::run($business, $from, (int) $v['year'], $to, (int) $v['new_year'], $v['day'], $what, $rolls, (bool) ($v['over'] ?? false), (string) $request->user()->getKey());
        } catch (EduException $e) {
            // Shown on the same page, so that nothing that was typed is lost.
            return $page($e->field === 'over')->with('asks', $e->field === 'over')->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->to(self::to('up'))->with('success', __('edu_students.done.up', array_map(fn (int $i) => EduSettings::num($i), $n)));
    }

    // ------------------------------------------------------------------ names that are taken off

    public function names(): View
    {
        $business = self::business();

        return self::page('names', ['months' => EduSettings::of($business)['wipe_months'], 'min' => (int) EduSettings::get('wipe_min'), 'max' => (int) EduSettings::get('wipe_max'), 'fees' => self::may('fee.view'),
            'rows' => Wiping::due($business, self::house(), CarbonImmutable::parse(EduSettings::today())->addMonthNoOverflow()->toDateString())]);
    }

    public function saveNames(Request $request): RedirectResponse
    {
        $request->merge(['wipe_months' => BanglaInput::digits((string) (is_scalar($request->input('wipe_months')) ? $request->input('wipe_months') : ''))]);
        $v = $request->validate(['wipe_months' => ['required', ...FieldRules::count((int) EduSettings::get('wipe_min'), (int) EduSettings::get('wipe_max'))]], [], (array) __('edu_students.fields'));
        EduSettings::save(self::business(), ['wipe_months' => (int) $v['wipe_months']]);

        return redirect()->to(self::to('names'))->with('success', __('edu_students.done.names'));
    }
}
