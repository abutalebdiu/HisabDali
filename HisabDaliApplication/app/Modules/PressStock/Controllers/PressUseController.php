<?php

namespace App\Modules\PressStock\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressStock\Models\PressUse;
use App\Modules\PressStock\Models\PressUseLine;
use App\Modules\PressStock\Requests\UndoUseRequest;
use App\Modules\PressStock\Requests\UseRequest;
use App\Modules\PressStock\Support\PackQty;
use App\Modules\PressStock\Support\PaperStock;
use App\Modules\PressStock\Support\PaperUse;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M46.04 What jobs took out of the stock: the list, writing it with the sheets of the estimate as a start, one entry, taking it back. Added by hand (batch 29). */
class PressUseController extends Controller
{
    use RefusesPaper;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $job = Str::isUuid($request->query('job')) ? PressJob::query()->find($request->query('job')) : null;

        return view('press_stock::uses.index', ['job' => $job, 'sees' => PaperStock::seesValue(), 'uses' => PaperUse::query($business)->when($job, fn ($q) => $q->where('job_id', $job->getKey()))->with(['job', 'lines.item.baseUnit', 'lines.item.packUnit'])->orderByDesc('no')->paginate((int) PressSettings::get('per_page'))->withQueryString()]);
    }

    /** ?job=… and, to write a wrong one anew, ?like=… */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $wanted = old('job_id', $request->query('job'));
        $job = Str::isUuid($wanted) ? PressJob::query()->with('estimate')->find($wanted) : null;

        if ($job === null) {
            return view('press_stock::uses.pick', ['jobs' => $this->jobs($business)]);
        }

        $like = Str::isUuid($request->query('like')) ? PressUse::query()->with('lines')->where('job_id', $job->getKey())->find($request->query('like')) : null;
        $beside = PaperStock::beside($business, $job);
        $rows = $this->rows($business, $beside, $like);
        $stores = Stores::options($business);

        return view('press_stock::uses.create', [
            'job' => $job, 'beside' => $beside, 'rows' => $rows, 'like' => $like, 'stores' => $stores, 'today' => PressSettings::today(), 'key' => (string) old('form_key', Str::uuid()), 'first' => max((int) PressSettings::get('use_rows'), count(array_filter($rows, fn (array $r) => $r['planned']))),
            'own' => collect($beside)->contains(fn (array $r) => $r['own']),
        ]);
    }

    public function store(UseRequest $request): RedirectResponse
    {
        $job = PressJob::query()->findOrFail($request->validated('job_id'));

        return $this->trying(function () use ($request, $job) {
            $use = PaperUse::write($job, $request->details(), (string) $request->user()->getKey());

            return redirect()->to(Access::allows('service.press.job.view') ? route('panel.press_jobs.show', $job).'#paper' : route('panel.press_stock.uses.show', $use))->with('success', __('press_stock.done.used', ['use' => $use->number()]));
        });
    }

    public function show(PressUse $pressUse): View
    {
        $pressUse->load(['job', 'store', 'voucher', 'creator:id,name', 'undoer:id,name', 'lines.item.baseUnit', 'lines.item.packUnit']);

        return view('press_stock::uses.show', ['use' => $pressUse, 'sees' => PaperStock::seesValue(), 'manages' => Access::allows('service.press.stock.manage') && (! VoucherAccess::ownerOnlyReverse() || VoucherAccess::isOwner())]);
    }

    public function undo(UndoUseRequest $request, PressUse $pressUse): RedirectResponse
    {
        return $this->trying(function () use ($request, $pressUse) {
            VoucherAccess::assertMayTakeBack();
            PaperUse::undo($pressUse, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.press_stock.uses.show', $pressUse)->with('success', __('press_stock.done.undone', ['use' => $pressUse->number()]));
        });
    }

    /** Jobs that are open, the latest first, then those that were handed over last. */
    private function jobs(Business $business)
    {
        return Jobs::query($business)->where('state', '<>', PressJob::CANCELLED)->orderByRaw("state = 'delivered'")->orderByDesc('serial')->limit(40)->get();
    }

    /**
     * The goods with a box each: those of the estimate first with what is still to be used, then what is there.
     *
     * @param  list<array<string, mixed>>  $beside
     * @return list<array{item: Item, now: int, planned: bool, packs: int, rest: string, spoilt: string, words: ?string}>
     */
    private function rows(Business $business, array $beside, ?PressUse $like): array
    {
        $plan = collect($beside)->filter(fn (array $r) => $r['item'] !== null && $r['plan'] !== null)->mapWithKeys(fn (array $r) => [(string) $r['item']->getKey() => max(0, $r['plan'] - $r['used'])])->all();
        $lines = $like?->lines->keyBy(fn (PressUseLine $l) => (string) $l->item_id);
        $rows = [];

        foreach (PaperStock::goods($business) as $id => [$item]) {
            $now = $item->stockCost ? Num::parse((string) $item->stockCost->qty_on_hand, Num::QTY) : 0;
            $line = $lines?->get($id);
            $planned = isset($plan[$id]) || $line !== null;

            if (! $planned && $now <= 0) {
                continue;
            }

            [$packs, $rest] = PackQty::split($item, $lines === null ? ($plan[$id] ?? 0) : ($line?->milli() ?? 0));
            $rows[] = ['item' => $item, 'now' => $now, 'planned' => $planned, 'packs' => $packs, 'rest' => PackQty::box($rest), 'spoilt' => PackQty::box($line?->milli('spoilt_base') ?? 0), 'words' => $line?->spoilt_words];
        }

        usort($rows, fn (array $a, array $b) => $b['planned'] <=> $a['planned']);

        return array_slice($rows, 0, (int) PressSettings::get('use_rows_max'));
    }
}
