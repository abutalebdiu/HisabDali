<?php

namespace App\Modules\EduStudents\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\EduStudents\Models\EduConsent;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Models\EduGroup;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * M73.01, M74.02 The list of students: page, search, paper and Excel, only
 * for who may see students. Names are encrypted, so a search reads the
 * students of the house and compares here (config search_max). Added by hand
 * (batch 43).
 */
final class StudentList
{
    /** here: everybody of now; group: one class; none: without a batch now; sms: no yes to SMS; left: who left. */
    public const VIEWS = ['here', 'none', 'sms', 'left'];

    /** @return Builder<EduStudent> */
    public static function query(Business $business, string $house, string $view = 'here', ?string $groupId = null): Builder
    {
        $current = fn (Builder $q) => $q->when($groupId !== null, fn (Builder $w) => $w->where('group_id', $groupId));

        return Students::query($business, $house)->with(['party', 'current.group'])
            ->when($view === 'left', fn (Builder $q) => $q->whereNotNull('left_on')->orderByDesc('left_on')->orderByDesc('number'))
            ->when($view !== 'left', fn (Builder $q) => $q->whereNull('left_on')->orderBy('number'))
            ->when($view === 'none', fn (Builder $q) => $q->whereDoesntHave('current'))
            ->when($groupId !== null && $view !== 'left', fn (Builder $q) => $q->whereHas('current', $current))
            ->when($view === 'sms', fn (Builder $q) => $q->whereRaw("coalesce((select c.given from edu_consents c where c.student_id = edu_students.id and c.party_id = edu_students.party_id and c.kind = ? order by c.seq desc limit 1), false) = false", [EduConsent::SMS]));
    }

    /** By name, name of the guardian, number or roll, and the last digits of the mobile. @return Collection<int, EduStudent> */
    public static function search(Business $business, string $house, string $words, bool $left = false): Collection
    {
        $words = trim((string) BanglaInput::text($words));

        if ($words === '') {
            return new Collection;
        }

        $digits = (string) preg_replace('/[\s\-+]+/', '', (string) BanglaInput::digits($words));
        $tail = ctype_digit($digits) && strlen($digits) >= 4 ? (string) preg_replace('/^(?:88)?0(?=1\d{9}$)/', '', $digits) : null;
        $flat = self::flat($words);

        return self::query($business, $house, $left ? 'left' : 'here')->limit((int) EduSettings::get('search_max'))->get()->filter(fn (EduStudent $s) => ctype_digit($digits)
            ? $s->number === (int) $digits || $s->current->contains(fn (EduEnrolment $e) => $e->roll === (int) $digits) || ($tail !== null && str_ends_with((string) $s->party?->mobile, $tail))
            : str_contains(self::flat((string) $s->name), $flat) || str_contains(self::flat((string) $s->party?->name), $flat))->values();
    }

    /** "ক্লাস পঞ্চম (ক), রোল ১২" for each class or batch of now; for the pages, no name in it. */
    public static function places(EduStudent $student, ?string $locale = null): string
    {
        return $student->current->map(fn (EduEnrolment $e) => $e->plain($locale))->implode(' · ');
    }

    /**
     * Rows of the paper and the file, by roll.
     *
     * @return list<array<string, string>>
     */
    public static function rows(Business $business, string $house, ?EduGroup $group, bool $mobiles): array
    {
        $rows = $group !== null
            ? Students::inGroup($business, $house, (string) $group->getKey())->map(fn (EduEnrolment $e) => [$e->student, [$e]])
            : self::query($business, $house)->get()->map(fn (EduStudent $s) => [$s, $s->current->all()]);

        return $rows->values()->map(fn (array $r) => [
            'number' => Display::number($r[0]->number), 'roll' => implode(', ', array_map(fn (EduEnrolment $e) => Display::number($e->roll), array_filter($r[1], fn (EduEnrolment $e) => $e->roll !== null))),
            'name' => $r[0]->label(), 'class' => implode(', ', array_map(fn (EduEnrolment $e) => $e->group->label(), $r[1])), 'guardian' => (string) $r[0]->party?->name,
            'mobile' => $mobiles ? PeopleList::mobile($r[0]->party?->mobile) : '', 'admitted_on' => Display::date($r[0]->admitted_on),
        ])->all();
    }

    /** @return list<string> */
    public static function columns(?EduGroup $group, bool $mobiles): array
    {
        return array_values(array_filter(['roll', 'name', $group === null ? 'class' : null, 'guardian', $mobiles ? 'mobile' : null, 'number', 'admitted_on']));
    }

    /** Written down when a list leaves the page: how many, with mobiles or not, never who. */
    public static function left(Business $business, string $house, string $how, bool $mobiles, int $n): void
    {
        Audit::record(Houses::key($house, 'student.'.$how), $business, summary: __('edu_students.audit.'.$how.'_'.($mobiles ? 'mobiles' : 'plain'), ['n' => EduSettings::num($n, 'bn')], 'bn'), meta: ['students' => $n, 'mobiles' => $mobiles], business: $business);
    }

    public static function excel(Business $business, User $user, string $house, ?EduGroup $group, bool $mobiles): Response
    {
        $rows = self::rows($business, $house, $group, $mobiles);
        self::left($business, $house, 'exported', $mobiles, count($rows));

        return ReportExport::excel([
            'business' => $business, 'user' => $user, 'title' => $group === null ? (string) Houses::say($house, 'edu_students.title') : $group->spoken(), 'period' => ReportPeriod::make('today', default: 'today'),
            'columns' => array_map(fn (string $key) => ['key' => $key, 'label' => (string) Houses::say($house, 'edu_students.columns.'.$key)], self::columns($group, $mobiles)),
            'rows' => $rows, 'totals' => null, 'filters' => [],
        ], 'students.xlsx');
    }

    /** Letters only: "মোঃ রাফি" and "মো: রাফি" are the same. */
    private static function flat(string $name): string
    {
        return \App\Modules\CommunityPeople\Support\People::flat($name);
    }
}
