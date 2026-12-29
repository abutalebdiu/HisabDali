<?php

namespace App\Modules\DiagReady\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ChamberPatients\Controllers\ChamberPages;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagPatients\Support\BillPatients;
use App\Modules\DiagReady\Support\PaperSms;
use App\Modules\DiagReady\Support\Ready;
use App\Modules\DiagReady\Support\ReadySettings;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M77.05 "কাগজ দেওয়া": which papers are not ready, which wait for their patient, which were handed over; by bill and by test. No word about what is in a paper, no file. By hand (batch 45): steps, not a list with forms. */
class DiagReadyController extends Controller
{
    use ChamberPages;

    private const LISTS = ['waiting', 'ready', 'handed'];

    public function index(Request $request): View
    {
        $business = self::business();
        $list = in_array($request->query('list'), self::LISTS, true) ? $request->query('list') : 'waiting';
        $typed = is_string($request->query('n')) ? trim(ChamberSettings::num($request->query('n'), 'en')) : '';
        $shared = ['list' => $list, 'n' => $typed, 'counts' => Ready::counts($business), 'record' => Access::allows('health.diagnostic.ready.record'), 'rules' => Access::allows('health.diagnostic.bill.manage'), 'send' => PaperSms::opens($business)];

        if ($typed === '' && $list === 'waiting' && $request->query('by') === 'test') {
            return view('diag_ready::ready.by_test', $shared + ['tests' => Ready::byTest($business)]);
        }

        $rows = match (true) {
            $typed !== '' => Bills::query($business)->where('number', preg_match('/^\d{1,9}$/', $typed) === 1 ? (int) $typed : 0),
            $list === 'ready' => Ready::uncollected($business),
            $list === 'handed' => Ready::handed($business),
            default => Ready::waiting($business),
        };
        $bills = $rows->with('lines')->paginate((int) ReadySettings::get('per_page'))->withQueryString();

        return view('diag_ready::ready.index', $shared + ['bills' => $bills] + self::beside($bills->items()));
    }

    public function mark(Request $request, string $bill): RedirectResponse
    {
        return $this->step($request, $bill, 'ready', fn (DiagBill $b, ?array $lines, string $user) => Ready::mark(self::business(), $b, $lines, $user));
    }

    public function unmark(Request $request, string $bill): RedirectResponse
    {
        return $this->step($request, $bill, 'unready', fn (DiagBill $b, ?array $lines, string $user) => Ready::unmark(self::business(), $b, $lines ?? [], $user));
    }

    public function hand(Request $request, string $bill): RedirectResponse
    {
        $data = $request->validate(['how' => ['required', Rule::in(Ready::HOW)], 'sure' => ['nullable', 'boolean']], attributes: (array) __('diag_ready.fields'));

        return $this->step($request, $bill, 'handed', fn (DiagBill $b, ?array $lines, string $user) => Ready::hand(self::business(), $b, $lines, $data['how'], $user, $request->boolean('sure')));
    }

    public function undo(Request $request, string $bill): RedirectResponse
    {
        return $this->step($request, $bill, 'back', fn (DiagBill $b, ?array $lines, string $user) => Ready::undoHand(self::business(), $b, $lines, $user));
    }

    /** From the list by test. */
    public function many(Request $request): RedirectResponse
    {
        $lines = $request->validate(['lines' => ['nullable', 'array', 'max:'.ReadySettings::get('by_test_max')], 'lines.*' => ['uuid']])['lines'] ?? [];

        return $this->doing(fn () => back()->with('success', __('diag_ready.done.many', ['n' => ChamberSettings::num(Ready::markMany(self::business(), $lines, (string) $request->user()->getKey()))])));
    }

    /** What stands beside the bills of a page, each asked once for all: names (only for who may see them), what is owed (only when the centre wants that said), SMS that went. @param list<DiagBill> $bills @return array<string, mixed> */
    private static function beside(array $bills): array
    {
        [$business, $bills] = [self::business(), collect($bills)];
        $ids = $bills->map(fn (DiagBill $b) => (string) $b->getKey())->all();
        $paid = $ids !== [] && Ready::warns($business) ? Bills::paidOf($ids) : null;

        return [
            'people' => BillPatients::namesOf($business, $bills->pluck('patient_id')), 'sms' => BillPatients::names($business) ? PaperSms::of($business, $ids) : [],
            'owed' => $paid === null ? [] : $bills->mapWithKeys(fn (DiagBill $b) => [(string) $b->getKey() => $b->net_paisa - ($paid[(string) $b->getKey()] ?? 0)])->all(),
        ];
    }

    /** @param \Closure(DiagBill, ?array<int, string>, string): DiagBill $do lines: null = all, by the button "all" */
    private function step(Request $request, string $id, string $done, \Closure $do): RedirectResponse
    {
        $lines = $request->validate(['lines' => ['nullable', 'array', 'max:200'], 'lines.*' => ['uuid'], 'all' => ['nullable', 'boolean']])['lines'] ?? [];
        $bill = Ready::find(self::business(), $id) ?? abort(404);

        return $this->doing(function () use ($request, $bill, $lines, $done, $do) {
            $do($bill, $request->boolean('all') ? null : $lines, (string) $request->user()->getKey());

            return back()->with('success', __('diag_ready.done.'.$done, ['bill' => $bill->label()]));
        });
    }
}
