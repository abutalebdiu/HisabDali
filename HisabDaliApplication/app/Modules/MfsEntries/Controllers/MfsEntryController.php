<?php

namespace App\Modules\MfsEntries\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\Money;
use App\Modules\MfsDays\Support\Days;
use App\Modules\MfsEntries\Models\MfsEntry;
use App\Modules\MfsEntries\Requests\MfsEntryRequest;
use App\Modules\MfsEntries\Requests\MfsTotalRequest;
use App\Modules\MfsEntries\Support\Entries;
use App\Modules\MfsEntries\Support\EntryReport;
use App\Modules\MfsFloats\Controllers\RefusesMfs;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsFloats\Support\FloatBook;
use App\Modules\MfsFloats\Support\MfsException;
use App\Modules\MfsFloats\Support\MfsSettings;
use App\Modules\MfsFloats\Support\PlainWord;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\Response;

/**
 * M65.02 The counter of an agent: cash in and cash out one by one, or the total
 * of a day. Written by hand (batch 39): it is one page that stays open, not a
 * list with a form. What was written is never changed, only taken back.
 */
class MfsEntryController extends Controller
{
    use RefusesMfs;

    public function index(Request $request): View
    {
        $business = self::business();
        $today = LedgerReport::today();
        $see = Access::allows('commerce.mfs_agent.float.view');
        $me = (string) $request->user()->getKey();
        $floats = $this->floats();
        $recent = MfsEntry::query()->where('day', $today)->when(! $see, fn ($q) => $q->where('created_by', $me))->with('float')->orderByDesc('entered_at')->orderByDesc('id')->limit((int) MfsSettings::get('recent'))->get();
        // The company stays: the one in the address, else his own last one.
        $float = $floats->firstWhere('id', $request->query('float')) ?? $floats->firstWhere('id', MfsEntry::query()->where('created_by', $me)->whereIn('kind', [MfsEntry::IN, MfsEntry::OUT])->orderByDesc('entered_at')->value('float_id')) ?? $floats->first();

        return view('mfs_entries::index', [
            'floats' => $floats, 'float' => $float, 'kind' => $request->query('kind') === MfsEntry::OUT ? MfsEntry::OUT : MfsEntry::IN, 'chips' => array_map(intval(...), (array) MfsSettings::get('chips')),
            'recent' => $recent, 'undo' => $this->undoable($recent, $me), 'rows' => $see ? collect(FloatBook::rows($business))->keyBy('id') : collect(), 'closed' => Days::closedFrom($business, $today), 'key' => (string) Str::uuid(), 'today' => $today,
        ]);
    }

    public function store(MfsEntryRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $data = $request->validated();
            $float = MfsFloat::query()->find($data['float_id']) ?? throw new MfsException('float', [], 'float_id', 'mfs_entries');
            $paisa = Money::toPaisa((string) $data['amount']);
            Entries::check($float, $data['kind'], $paisa, 1);
            $below = $request->boolean('sure') ? null : FloatBook::below(self::business(), $float, $data['kind'], $paisa);

            if ($below !== null) {
                return self::belowZero($below['account'], $below['balance']);
            }

            Entries::write(self::business(), $float, $data['kind'], $paisa, 1, ['key' => $data['form_key']], (string) $request->user()->getKey());

            return redirect()->route('panel.mfs_entries.index', ['float' => $float->getKey(), 'kind' => $data['kind']])->with('success', __('mfs_entries.done.'.$data['kind'], ['name' => $float->name, 'sum' => Money::show($paisa)]));
        });
    }

    /** "দিনের মোট লিখুন". */
    public function total(Request $request): View
    {
        return view('mfs_entries::total', ['floats' => $this->floats(), 'day' => LedgerReport::pickDate($request->query('day'), LedgerReport::today()), 'key' => (string) Str::uuid()]);
    }

    public function storeTotal(MfsTotalRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $business = self::business();
            $sums = $request->sums();
            $floats = MfsFloat::query()->whereIn('id', array_column($sums, 'float'))->get()->keyBy(fn (MfsFloat $f) => (string) $f->getKey());

            foreach ($sums as $sum) {
                Entries::check($floats[$sum['float']] ?? null, $sum['kind'], $sum['paisa'], (int) $sum['n']);
            }

            if (! $request->boolean('sure') && ($below = self::belowAll($business, $sums)) !== null) {
                return self::belowZero($below['account'], $below['balance']);
            }

            DB::transaction(function () use ($request, $business, $sums, $floats) {
                foreach ($sums as $sum) {
                    // One key for each line of the form, always the same one for the same form.
                    $key = (string) Uuid::uuid5((string) $request->validated('form_key'), $sum['float'].'.'.$sum['kind']);
                    Entries::write($business, $floats[$sum['float']], $sum['kind'], $sum['paisa'], $sum['n'], ['key' => $key, 'day' => $request->validated('day')], (string) $request->user()->getKey());
                }
            });

            return redirect()->route('panel.mfs_entries.index')->with('success', __('mfs_entries.done.total', ['n' => Display::number(count($sums))]));
        });
    }

    /** All entries of a day, for who may see the floats. */
    public function all(Request $request): View
    {
        $day = LedgerReport::pickDate($request->query('day'), LedgerReport::today());
        $rows = MfsEntry::query()->where('day', $day)->when(is_string($request->query('float')) && Str::isUuid($request->query('float')), fn ($q) => $q->where('float_id', $request->query('float')))
            ->with(['float', 'by:id,name', 'voucher:id,number'])->orderByDesc('entered_at')->orderByDesc('id')->paginate((int) MfsSettings::get('per_page'))->withQueryString();

        return view('mfs_entries::all', ['day' => $day, 'rows' => $rows, 'floats' => MfsFloat::query()->orderBy('sort')->pluck('name', 'id')->all(), 'undo' => $this->undoable($rows->getCollection(), (string) $request->user()->getKey()), 'closed' => Days::closedFrom(self::business(), $day)]);
    }

    /** "ভুল হয়েছে". */
    public function undo(Request $request, MfsEntry $mfsEntry): RedirectResponse
    {
        $word = trim((string) ($request->validate(['word' => ['nullable', 'string', ...PlainWord::rules(120)]], [], ['word' => __('mfs_entries.undo.word')])['word'] ?? ''));

        return $this->doing(function () use ($request, $mfsEntry, $word) {
            $me = (string) $request->user()->getKey();
            abort_unless(! $mfsEntry->stands() || ($this->mayReverse() && Entries::mayUndo($mfsEntry, $me, Access::allows('commerce.mfs_agent.entry.manage'))), 403);
            Entries::undo($mfsEntry, trim(__('mfs_entries.undo.reason', [], 'bn').' '.$word), $me);

            return back()->with('success', __('mfs_entries.done.undone', ['sum' => Money::show($mfsEntry->amount_paisa)]));
        });
    }

    public function report(Request $request): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), EntryReport::BY, true) ? (string) $request->query('by') : EntryReport::BY[0];
        $entry = ReportRegistry::find(EntryReport::REPORT);
        $report = EntryReport::report($business, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return EntryReport::respond($business, $request->user(), $entry, $period, $by, $report, $format);
        }

        return view('mfs_entries::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => EntryReport::columns($by), 'rows' => array_map(fn ($r) => EntryReport::cells($r, $by), $report['rows']), 'totals' => EntryReport::totals($report, $by)]);
    }

    /** Floats with a company of mobile banking. @return Collection<int, MfsFloat> */
    private function floats(): Collection
    {
        return MfsFloat::query()->inUse()->where('kind', MfsFloat::AGENT)->get();
    }

    /** The owner may keep taking back for himself (VoucherAccess). */
    private function mayReverse(): bool
    {
        return VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse();
    }

    /** Ids of those this person may take back. @param Collection<int, MfsEntry> $entries @return list<string> */
    private function undoable(Collection $entries, string $me): array
    {
        if (! $this->mayReverse()) {
            return [];
        }

        $manage = Access::allows('commerce.mfs_agent.entry.manage');
        // Only the newest that stands can be his own last one: no query for each row.
        $own = $manage ? null : $entries->first(fn (MfsEntry $e) => $e->stands() && (string) $e->created_by === $me);

        return $entries->filter(fn (MfsEntry $e) => $manage ? $e->stands() : $e === $own && Entries::mayUndo($e, $me, false))->map(fn (MfsEntry $e) => (string) $e->getKey())->values()->all();
    }

    /** Which float or the drawer would be below zero after all of these. @param list<array{float: string, kind: string, paisa: int, n: ?int}> $sums @return ?array{account: string, balance: int} */
    private static function belowAll(Business $business, array $sums): ?array
    {
        $change = [];

        foreach ($sums as $s) {
            $sign = $s['kind'] === MfsEntry::IN ? 1 : -1;
            $change['drawer'] = ($change['drawer'] ?? 0) + $sign * $s['paisa'];
            $change[$s['float']] = ($change[$s['float']] ?? 0) - $sign * $s['paisa'];
        }

        foreach (FloatBook::rows($business) as $row) {
            $after = $row['balance'] + ($change[$row['id']] ?? 0);

            if ($after < 0 && ($change[$row['id']] ?? 0) < 0) {
                return ['account' => $row['name'], 'balance' => $after];
            }
        }

        return null;
    }
}
