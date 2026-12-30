<?php

namespace App\Modules\WorkWages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FactoryOrders\Models\FactoryRun;
use App\Modules\Ledger\Support\Money;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Requests\WorkWageRequest;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\RunMakers;
use App\Modules\WorkWages\Support\Shared;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageBook;
use App\Modules\WorkWages\Support\WageException;
use App\Modules\WorkWages\Support\WageSettings;
use App\Modules\WorkWages\Support\Works;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M70.03, M71.03, M72.03 "কাজ লিখুন": work that has no paper of its own, the latest work, a sum for a job; and who made a run of a production order. Who sees no wages writes the work without a sum. Added by hand (batch 42). */
class WorkEntryController extends Controller
{
    use WagePages;

    /** ?order=… from the page of an order */
    public function index(Request $request): View
    {
        [$business, $trade] = [self::business(), self::trade()];
        $rows = Entries::query($business, $trade)->with(['party:id,name', 'item.baseUnit', 'operation:id,code,title'])->orderByDesc('day')->orderByDesc('created_at')->orderByDesc('id')->simplePaginate((int) WageSettings::get('per_page'))->withQueryString();

        return self::page('work', [
            'rows' => $rows, 'names' => People::all($business, $trade), 'goods' => Works::goods($business, $trade), 'steps' => Works::steps($business, $trade), 'orders' => Works::options($business, $trade), 'order' => self::asked($request, 'order'),
            'today' => WageBook::today(), 'formKey' => (string) Str::uuid(), 'mayRecord' => self::mayRecord(),
        ]);
    }

    public function store(WorkWageRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            [$business, $trade, $v] = [self::business(), self::trade(), $request->validated()];

            // The same form once more: it is written already.
            if (Entries::of(WorkEntry::HAND, [$request->key()])->where('business_id', $business->getKey())->isEmpty()) {
                filled($v['operation_id'] ?? null) && ! isset(Works::options($business, $trade)[$v['operation_id']]) && throw new WageException('order', [], 'operation_id');
                $entry = Entries::write($business, $trade, [
                    'source_type' => WorkEntry::HAND, 'source_id' => $request->key(), 'party_id' => $v['party_id'], 'contract' => isset(People::contractors($business, $trade)[strtolower($v['party_id'])]), 'day' => $v['work_day'], 'kind' => $v['kind'],
                    'operation_id' => $v['operation_id'] ?? null, 'item_id' => $v['item_id'] ?? null, 'step' => $v['step'] ?? null, 'qty' => $v['qty'] ?? null, 'words' => $v['work_words'] ?? null,
                    'amount_paisa' => $v['kind'] === WorkEntry::JOB && filled($v['sum'] ?? null) && self::mayManage() ? Money::toPaisa((string) $v['sum']) : null,
                ], (string) $request->user()->getKey());
                Audit::record(Trades::get($trade)['area'].'.wage.work_written', $entry, summary: __('work_wages.audit.work_written', ['what' => $entry->load(['party', 'item'])->auditLabel()], 'bn'), business: $business);
                $waits = $entry->amount_paisa === null;
            }

            return back()->with('success', __('work_wages.done.'.(($waits ?? false) ? 'written_waits' : 'written')));
        });
    }

    /** Written wrongly. Work of another paper is changed there. */
    public function drop(Request $request, WorkEntry $entry): RedirectResponse
    {
        self::own($entry);

        return $this->doing(function () use ($entry) {
            abort_unless($entry->source_type === WorkEntry::HAND || $entry->kind === WorkEntry::DAY, 404);
            Entries::dropOne($entry);
            Audit::record(Trades::get(self::trade())['area'].'.wage.work_dropped', $entry, summary: __('work_wages.audit.work_dropped', ['what' => $entry->load(['party', 'item'])->auditLabel()], 'bn'), business: self::business());

            return back()->with('success', __('work_wages.done.dropped'));
        });
    }

    /** The sum of a job, set by who sees wages. */
    public function agree(WorkWageRequest $request, WorkEntry $entry): RedirectResponse
    {
        self::own($entry);
        // A commission follows its rule (batch 47).
        abort_if(in_array($entry->source_type, ['garage_bill_line', WorkEntry::BACK], true), 404);

        return $this->doing(function () use ($request, $entry) {
            Entries::agree($entry, Money::toPaisa((string) $request->validated('amount')));
            Audit::record(Trades::get(self::trade())['area'].'.wage.agreed', $entry, summary: __('work_wages.audit.agreed', ['what' => $entry->load(['party', 'item'])->auditLabel()], 'bn'), business: self::business());

            return back()->with('success', __('work_wages.done.agreed'));
        });
    }

    /** M70.03 Who made what one run of a production order says. */
    public function makers(string $run): View
    {
        $row = $this->run($run);
        $have = RunMakers::of([$run])->flatten(1);

        return self::page('makers', ['run' => $row, 'have' => $have, 'locked' => $have->contains(fn (WorkEntry $e) => $e->isReckoned()), 'names' => People::options(self::business(), Trades::FACTORY) + $have->mapWithKeys(fn (WorkEntry $e) => [(string) $e->party_id => (string) $e->party?->name])->all(), 'steps' => Works::steps(self::business(), Trades::FACTORY)]);
    }

    public function makersSave(WorkWageRequest $request, string $run): RedirectResponse
    {
        $row = $this->run($run);

        return $this->doing(function () use ($request, $row) {
            RunMakers::write($row, Shared::rows($request->validated('people')), (string) $request->user()->getKey());

            return redirect()->route('panel.factory_orders.show', $row->order_id)->with('success', __('work_wages.makers.saved'));
        });
    }

    private function run(string $id): FactoryRun
    {
        return FactoryRun::query()->with(['item.baseUnit', 'order.operation'])->findOrFail($id);
    }
}
