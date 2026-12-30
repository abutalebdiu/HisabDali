<?php

namespace App\Modules\StaffMoney\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrPost;
use App\Modules\Ledger\Support\Money;
use App\Modules\StaffMoney\Support\Advances;
use App\Modules\StaffMoney\Support\SalaryLook;
use App\Modules\StaffMoney\Support\StaffBook;
use App\Modules\StaffMoney\Support\StatementDays;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** M79.09 The book of employees: who is owed what and has what out, and the statement of one with print and CSV. Every look is in the change log. Added by hand (batch 19). */
class StaffBookController extends Controller
{
    public function index(Request $request): View
    {
        SalaryLook::list('staff_book');
        $section = $this->section($request);
        $rows = StaffBook::everybody(CurrentBusiness::get(), $section);

        return view('staff_money::book.index', ['rows' => $rows, 'section' => $section, 'sections' => HrPost::query()->where('kind', 'section')->orderBy('name')->pluck('name', 'id')->all()] + $this->sums($rows));
    }

    public function csv(Request $request): StreamedResponse
    {
        $rows = StaffBook::everybody(CurrentBusiness::get(), $this->section($request));
        Audit::record('hr.salary.exported', null, summary: __('staff_money.audit.exported', [], 'bn'), meta: ['rows' => $rows->count()]);

        return $this->file('salary-book.csv', function ($out) use ($rows) {
            \App\Support\Csv::put($out, [__('hr.fields.number'), __('hr.fields.name'), __('hr.fields.post_id'), __('staff_money.owed'), __('staff_money.out')]);

            foreach ($rows as $row) {
                \App\Support\Csv::put($out, [...array_map($this->plain(...), [$row['employee']->number, $row['employee']->displayName(), $row['employee']->post?->name]), Money::toTaka($row['owed']), Money::toTaka($row['out'])]);
            }
        });
    }

    /** print=1 is the page for paper. */
    public function show(Request $request, Employee $employee): View
    {
        SalaryLook::at($employee->load(['party', 'post', 'business', 'membership']));
        [$from, $to] = StatementDays::of($request);

        return view($request->boolean('print') ? 'staff_money::book.print' : 'staff_money::book.show', [
            'employee' => $employee, 'business' => CurrentBusiness::get(), 'from' => $from, 'to' => $to, 'book' => StaffBook::statement($employee, $from, $to), 'owed' => StaffBook::owedTo($employee), 'out' => StaffBook::outOf($employee),
            'advances' => ($given = Advances::given($employee)), 'left' => Advances::left($given), 'loose' => Advances::loose($employee),
        ]);
    }

    public function statementCsv(Request $request, Employee $employee): StreamedResponse
    {
        SalaryLook::at($employee->load(['party', 'membership']));
        [$from, $to] = StatementDays::of($request);
        Audit::record('hr.salary.exported', $employee, summary: __('staff_money.audit.exported_one', ['name' => $employee->auditLabel()], 'bn'), meta: ['from' => $from, 'to' => $to]);

        return $this->file('salary-'.$employee->number.'-'.$from.'-'.$to.'.csv', fn ($out) => self::write($out, StaffBook::statement($employee, $from, $to), $from));
    }

    /** @param resource $out @param array<string, mixed> $book */
    public static function write($out, array $book, string $from): void
    {
        \App\Support\Csv::put($out, array_map(fn ($k) => __('staff_money.columns.'.$k), ['date', 'what', 'earned', 'paid', 'owed', 'given', 'back', 'out']));
        \App\Support\Csv::put($out, [$from, __('staff_money.opening'), '', '', Money::toTaka($book['opening']['owed']), '', '', Money::toTaka($book['opening']['out'])]);

        foreach ($book['rows'] as $row) {
            \App\Support\Csv::put($out, [$row['date']->toDateString(), ($row['undo'] ? __('staff_money.undone').': ' : '').$row['what'], ...array_map(fn ($k) => Money::toTaka($row[$k]), ['earned', 'paid', 'owed', 'given', 'back', 'out'])]);
        }
    }

    /** @param \Illuminate\Support\Collection<int, array<string, mixed>> $rows @return array<string, int> */
    private function sums(\Illuminate\Support\Collection $rows): array
    {
        return ['owedSum' => $rows->sum(fn ($r) => max(0, $r['owed'])), 'outSum' => $rows->sum(fn ($r) => max(0, $r['out']))];
    }

    private function file(string $name, \Closure $write): StreamedResponse
    {
        return response()->streamDownload(function () use ($write) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $write($out);
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A name that starts like a formula stays a name in Excel. */
    private function plain(?string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', (string) $value) ? "'".$value : (string) $value;
    }

    private function section(Request $request): ?string
    {
        $id = $request->query('section');

        return is_string($id) && Str::isUuid($id) ? $id : null;
    }
}
