<?php

namespace App\Modules\EduDays\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\EduDays\Support\Attendance;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\FlatCharges\Support\Rates;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M74.03 The attendance of one batch in a month: days across, students down; on the page, on paper and as Excel. Names only for who may see students. Written by hand (batch 44). */
class SheetController extends Controller
{
    use DayPages;

    /** ?group=&month=2027-01 */
    public function index(Request $request): View
    {
        return view('edu_days::coaching.sheet', $this->sheet($request));
    }

    public function paper(Request $request): View
    {
        $data = $this->sheet($request);
        abort_if($data['batch'] === null, 404);
        self::left('printed', $data);

        return view('edu_days::coaching.sheet_print', $data + ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for(self::business(), 'invoice', paper: 'a4'),
            'title' => __('edu_days.sheet.title'), 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka'))]);
    }

    public function excel(Request $request): Response
    {
        // A file leaves the house: its own key, as for the list of students (EduListController).
        abort_unless(Access::allows('core.report.report.export'), 403);
        $data = $this->sheet($request);
        abort_if($data['batch'] === null, 404);
        self::left('exported', $data);
        $w = fn (string $k) => (string) __('edu_days.sheet.'.$k);
        $columns = [['key' => 'roll', 'label' => $w('roll')], ['key' => 'who', 'label' => $w('student')]];

        foreach ($data['sessions'] as $s) {
            $columns[] = ['key' => 'd'.$s->getKey(), 'label' => Display::date($s->day).' '.Display::digits((string) $s->from_time)];
        }

        foreach (['came', 'late', 'absent', 'told', 'percent'] as $k) {
            $columns[] = ['key' => $k, 'label' => $w($k)];
        }

        $rows = array_map(function (object $r) use ($data) {
            $row = ['roll' => $r->roll, 'who' => $r->who];

            foreach ($data['sessions'] as $s) {
                $state = $r->states[(string) $s->getKey()] ?? null;
                $row['d'.$s->getKey()] = $state === null ? '' : (string) __('edu_days.states.'.$state);
            }

            return $row + ['came' => Display::number($r->came), 'late' => Display::number($r->late), 'absent' => Display::number($r->absent), 'told' => Display::number($r->told), 'percent' => $r->percent === null ? '' : Display::number($r->percent).'%'];
        }, $data['rows']);

        return ReportExport::excel(['business' => self::business(), 'user' => $request->user(), 'title' => $w('title').': '.$data['batch']->name(), 'period' => ReportPeriod::make('custom', ...Sessions::span($data['month'])), 'columns' => $columns, 'rows' => $rows, 'totals' => null, 'filters' => []], 'attendance.xlsx');
    }

    /** @return array<string, mixed> */
    private function sheet(Request $request): array
    {
        $month = self::monthOf($request);
        $batches = self::batches($month);
        $batch = self::chosen($request, $batches);
        $names = self::may('student.view');

        return ['month' => $month, 'month_words' => Rates::month($month.'-01'), 'batches' => $batches, 'batch' => $batch, 'names' => $names] + ($batch === null ? ['sessions' => collect(), 'rows' => [], 'count' => null] : Attendance::sheet($batch, $month, $names));
    }

    /** How many, never who. @param array<string, mixed> $data */
    private static function left(string $how, array $data): void
    {
        /** @var Business $b */
        $b = self::business();
        Audit::record('education.coaching.presence.'.$how, $b, summary: __('edu_days.audit.'.$how, ['batch' => $data['batch']->name(), 'month' => $data['month_words']], 'bn'), meta: ['students' => count($data['rows']), 'month' => $data['month'], 'names' => $data['names']], business: $b);
    }
}
