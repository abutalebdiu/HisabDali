<?php

namespace App\Modules\Livestock\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FarmKnowledge\Support\Knowledge;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Requests\ReasonRequest;
use App\Modules\Livestock\Requests\RecordRequest;
use App\Modules\Livestock\Support\Care;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\StockPick;
use App\Modules\Livestock\Support\Units;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M30.02 Writing one record, the list of all, one record and taking it back. Added by hand (batch 25). */
class RecordController extends Controller
{
    use Refuses;

    public const REVERSE_KEY = 'core.ledger.expense.reverse';

    public function index(Request $request): View
    {
        $business = $this->business();
        $today = CarbonImmutable::parse(LivestockSettings::today());
        $day = fn (string $key, CarbonImmutable $else) => is_string($request->query($key)) && preg_match('/^\d{4}-\d\d-\d\d$/', $request->query($key)) === 1 && strtotime($request->query($key)) !== false ? CarbonImmutable::parse($request->query($key)) : $else;
        $to = $day('to', $today);
        $from = $day('from', $to->subDays(30));
        $of = Units::resolve($business, is_string($request->query('of')) ? $request->query('of') : null);
        $all = ['in', 'out', 'count', ...LivestockRecord::WRITTEN];
        $kind = in_array($request->query('kind'), $all, true) ? $request->query('kind') : null;
        $records = LivestockRecord::query()->whereBetween('done_on', [min($from, $to)->toDateString(), max($from, $to)->toDateString()])->when($kind, fn ($q) => $q->where('kind', $kind))
            ->when($of, fn ($q) => $q->where('livestock_unit_id', $of[0]->getKey())->when($of[1], fn ($w) => $w->where('livestock_batch_id', $of[1]->getKey())))
            ->with(['unitRow.asset', 'batch.operation', 'batchKind'])->orderByDesc('done_on')->orderByDesc('created_at')->orderByDesc('id')->paginate((int) LivestockSettings::get('per_page'))->withQueryString();
        $options = Units::options($business);

        if ($of !== null) {
            $key = Units::key(...$of);
            $options += [$key => ($of[1] !== null ? $of[0]->asset->name.': '.$of[1]->operation->title : $of[0]->label())];
        }

        return view('livestock::records.index', ['records' => $records, 'options' => $options, 'of' => $of === null ? null : Units::key(...$of), 'kind' => $kind, 'kinds' => $all, 'from' => $from->toDateString(), 'to' => $to->toDateString()]);
    }

    public function create(Request $request): View
    {
        $business = $this->business();
        $key = old('of', $request->query('of'));
        $of = Units::resolve($business, is_string($key) ? $key : null);
        $kind = old('kind', $request->query('kind'));

        if ($of === null) {
            return view('livestock::records.pick', ['holders' => Units::holders($business), 'kind' => is_string($kind) ? $kind : null]);
        }

        [$unit, $batch] = $of;
        // A flock that is over: only what was forgotten, on one of its days (batch 51).
        $late = $batch !== null && ! $unit->isPond() && ! $batch->isRunning();
        $kinds = $late ? Records::LATE : Records::kindsFor($unit, $batch);
        $kind = in_array($kind, $kinds, true) ? $kind : $kinds[0];
        $answers = old('answers', $request->query('answers'));
        $first = is_string($answers) && Str::isUuid($answers) ? Care::due()->where('livestock_unit_id', $unit->getKey())->where('livestock_batch_id', $batch?->getKey())->find($answers) : null;
        $costs = in_array($kind, Records::COSTS, true);
        $sources = $costs ? array_values(array_diff(RecordRequest::sources(), $late ? ['stock'] : [])) : [];
        $pays = in_array('bought', $sources, true) ? MoneyAccounts::options() : [];

        return view('livestock::records.create', [
            'unit' => $unit, 'batch' => $batch, 'key' => Units::key($unit, $batch), 'kinds' => $kinds, 'kind' => $kind, 'first' => $first, 'late' => $late, 'today' => $late ? $batch->operation->ends_on->toDateString() : LivestockSettings::today(), 'formKey' => (string) Str::uuid(),
            'fish' => $batch !== null && $unit->isPond() ? $batch->kinds->pluck('name', 'id')->all() : [], 'sources' => $sources, 'items' => in_array('stock', $sources, true) ? StockPick::items($business) : [], 'stores' => in_array('stock', $sources, true) ? Stores::options($business, false) : [],
            'payments' => $pays, 'payment' => $pays === [] ? null : (Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays)), 'parties' => $pays === [] ? [] : $this->parties(),
            'waits' => Records::waitsFor($unit), 'entries' => $kind === 'treatment' ? Knowledge::published($unit->isPond() ? 'fish' : 'animal')->mapWithKeys(fn ($e) => [(string) $e->getKey() => $e->name()])->all() : [],
        ]);
    }

    public function store(RecordRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            [$unit, $batch] = Units::resolve($this->business(), (string) $request->validated('of')) ?? throw new LivestockException('unit', [], 'of');
            $data = $request->details();
            $kind = (string) $request->validated('kind');

            if (filled($data['entry_id'] ?? null)) {
                $entry = Knowledge::find((string) $data['entry_id']);

                if ($entry === null || $entry->subject !== ($unit->isPond() ? 'fish' : 'animal')) {
                    throw new LivestockException('entry', [], 'entry_id');
                }

                $data['entry_id'] = (string) $entry->getKey();
            }

            if ($batch !== null && ! $unit->isPond() && ! $batch->isRunning()) {
                $data = ['late' => true, 'next_on' => null] + $data;
            }

            $record = Records::write($unit, $batch, $kind, $data, (string) $request->user()->getKey());
            $back = $batch !== null ? redirect()->route('panel.livestock.batches.show', $batch) : redirect()->route('panel.livestock.show', $unit);

            return $back->with('success', __('livestock.done.'.($kind === 'birth' && $unit->isAnimal() && $record->qty > 0 ? 'birth' : 'record')));
        });
    }

    public function show(LivestockRecord $record): View
    {
        $record->load(['unitRow.asset', 'batch.operation', 'batchKind', 'voucher', 'creator:id,name', 'canceller:id,name']);

        return view('livestock::records.show', [
            'record' => $record, 'mayCancel' => $this->mayCancel($record), 'least' => ReasonRequest::least($record), 'entry' => filled($record->detail('entry_id')) ? Knowledge::find((string) $record->detail('entry_id')) : null,
            'open' => ! $record->isCancelled() && $record->next_on !== null && $record->answered_by === null,
        ]);
    }

    public function cancel(ReasonRequest $request, LivestockRecord $record): RedirectResponse
    {
        if ($record->voucher_id !== null && ($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        abort_unless($record->voucher_id === null || Access::allows(self::REVERSE_KEY), 403);

        return $this->doing(function () use ($request, $record) {
            Records::cancel($record, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.livestock.records.show', $record)->with('success', __('livestock.done.cancelled'));
        });
    }

    /** The next date is not needed, or needed after all. */
    public function next(Request $request, LivestockRecord $record): RedirectResponse
    {
        $drop = ! $request->boolean('again');
        abort_if($record->isCancelled(), 404);
        Records::dropNext($record, $drop);

        return redirect()->route('panel.livestock.records.show', $record)->with('success', __('livestock.done.'.($drop ? 'dropped' : 'again')));
    }

    /** Money or stock goes back only with the right to reverse an expense. */
    private function mayCancel(LivestockRecord $record): bool
    {
        return ! $record->isCancelled() && Access::allows('agri.livestock.record.cancel') && ($record->voucher_id === null || Access::allows(self::REVERSE_KEY)) && $record->detail('owner') === null && $record->detail('finish') === null
            && ! ($record->unitRow->isAnimal() && $record->kind === LivestockRecord::IN) && ($record->batch === null || $record->batch->isRunning());
    }
}
