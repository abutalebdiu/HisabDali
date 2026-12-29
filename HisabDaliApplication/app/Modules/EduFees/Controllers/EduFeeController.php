<?php

namespace App\Modules\EduFees\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\EduFees\Requests\FeeRequest;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\FeeList;
use App\Modules\EduFees\Support\FeeSettings;
use App\Modules\EduFees\Support\Heads;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduTutor\Support\FeeDesk;
use App\Modules\FlatCharges\Support\Rates as Months;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M73.02, M74.02 The fees at a glance: find somebody, taken today, dues by class (paper, Excel), who paid ahead, settings. Written by hand: worked out, no list-and-form page (batch 43). */
class EduFeeController extends Controller
{
    use FeePages;

    private const COLUMNS = ['group', 'student', 'roll', 'months', 'since', 'late', 'owed'];

    /** ?group=…; a name to look for is posted to find(). */
    public function index(Request $request): View
    {
        [$business, $house] = [self::business(), self::house()];

        // M75.02 A tutor has a few guardians: all who have to pay stand here at once, nobody is looked for.
        if ($house === Houses::TUTOR) {
            return self::page('tutor', 'index', FeeDesk::page($business, self::may('fee.take'), self::may('student.view')));
        }

        $words = $request->isMethod('POST') ? self::words($request) : '';
        $groupId = $this->group($request);
        $found = $words === '' && $groupId === null ? collect() : FeeList::find($business, $house, $words, $groupId, self::may('student.view'));
        $month = Charges::thisMonth();

        return self::page('index', 'index', ['words' => $words, 'group' => $groupId, 'groups' => Groups::options($business, $house), 'asked' => $words !== '' || $groupId !== null, 'found' => $found,
            'states' => $found->isEmpty() ? [] : Charges::state($business, $house, $found->map(fn (EduStudent $s) => (string) $s->getKey())->all()),
            'takings' => Receipts::takings($business, $house, Charges::today()), 'month' => $month, 'run' => Charges::monthOf($business, $house, $month), 'hasRate' => Heads::hasMonthly($business, $house, $month), 'heads' => Heads::query($business, $house)->exists(), 'auto' => FeeSettings::of($business, $house)['auto']]);
    }

    public function find(Request $request): View
    {
        return $this->index($request);
    }

    public function dues(Request $request): View
    {
        $groupId = $this->group($request);
        $rows = FeeList::dues(self::business(), self::house(), $groupId);

        return self::page('dues', 'dues', ['rows' => $rows, 'group' => $groupId, 'groups' => Groups::options(self::business(), self::house()), 'n' => $rows->flatten(1)->unique(fn (object $r) => (string) $r->student->getKey())->count(), 'owed' => (int) $rows->flatten(1)->sum('owed'), 'excel' => Access::allows('core.report.report.export')]);
    }

    /** The dues on paper; ?export=xlsx the file. Names only for who may see students. */
    public function duesPaper(Request $request): View|Response
    {
        $business = self::business();
        $rows = FeeList::dues($business, self::house(), $this->group($request))->flatten(1);
        $table = $rows->map(fn (object $r) => ['group' => $r->group, 'student' => self::may('student.view') ? $r->student->label() : (string) __('edu_fees.student_no', ['n' => Display::number($r->student->number)]), 'roll' => self::roll($r), 'months' => Display::number($r->months), 'since' => SheetList::date($r->since), 'late' => SheetList::sum($r->late), 'owed' => SheetList::sum($r->owed)])->all();
        $totals = ['group' => (string) __('reports.total'), 'late' => SheetList::sum((int) $rows->sum('late')), 'owed' => SheetList::sum((int) $rows->sum('owed'))];
        $title = (string) __('edu_fees.dues.title');
        $words = fn (string $k): string => (string) Houses::say(self::house(), 'edu_fees.dues.columns.'.$k);

        if ($request->query('export') === 'xlsx') {
            abort_unless(Access::allows('core.report.report.export'), 403);
            Audit::record(Houses::key(self::house(), 'fee.dues_exported'), $business, summary: __('edu_fees.audit.dues_left', [], 'bn'), meta: ['rows' => $rows->count()], business: $business);

            return ReportExport::excel(['business' => $business, 'user' => $request->user(), 'title' => $title, 'period' => ReportPeriod::make('today', default: 'today'),
                'columns' => array_map(fn (string $k) => ['key' => $k, 'label' => $words($k), 'money' => in_array($k, ['late', 'owed'], true), 'numeric' => in_array($k, ['roll', 'months', 'late', 'owed'], true)], self::COLUMNS), 'rows' => $table, 'totals' => $totals, 'filters' => []], 'fee-dues.xlsx');
        }

        return self::page('print.dues', 'dues', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: 'a4'), 'title' => $title, 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')), 'rows' => $table, 'totals' => $totals, 'columns' => self::COLUMNS]);
    }

    public function ahead(): View
    {
        return self::page('ahead', 'ahead', ['rows' => FeeList::ahead(self::business(), self::house())]);
    }

    public function settings(): View
    {
        $month = Charges::thisMonth();

        return self::page('settings', 'settings', ['set' => FeeSettings::of(self::business(), self::house()), 'run' => Charges::monthOf(self::business(), self::house(), $month), 'month' => Months::month($month)]);
    }

    public function updateSettings(FeeRequest $request): RedirectResponse
    {
        FeeSettings::save(self::business(), self::house(), ['due_day' => (int) $request->validated('due_day'), 'auto' => $request->boolean('auto')]);

        return redirect()->to(self::to('fees.settings'))->with('success', __('edu_fees.done.settings'));
    }

    private static function roll(object $row): string
    {
        $roll = $row->student->current->first(fn ($e) => (string) $e->group_id === (string) $row->group_id)?->roll;

        return $roll === null ? '' : Display::number($roll);
    }

    /** ?group=… when it is a class of this house. */
    private function group(Request $request): ?string
    {
        $id = is_string($request->input('group')) && \Illuminate\Support\Str::isUuid($request->input('group')) ? strtolower((string) $request->input('group')) : null;

        return Groups::find(self::business(), self::house(), $id) === null ? null : $id;
    }
}
