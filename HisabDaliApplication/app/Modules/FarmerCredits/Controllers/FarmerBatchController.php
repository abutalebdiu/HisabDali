<?php

namespace App\Modules\FarmerCredits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FarmerCredits\Models\FarmerBatch;
use App\Modules\FarmerCredits\Requests\FarmerBatchRequest;
use App\Modules\FarmerCredits\Requests\GiveGoodsRequest;
use App\Modules\FarmerCredits\Support\CreditSales;
use App\Modules\FarmerCredits\Support\FarmerBatches;
use App\Modules\FarmerCredits\Support\FarmerException;
use App\Modules\FarmerCredits\Support\Farmers;
use App\Modules\FarmerCredits\Support\FarmerSettings;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M60.02 The batches of a farmer: a new one, its days, goods on credit for it, and sales of the counter put to it. Added by hand (batch 36). */
class FarmerBatchController extends Controller
{
    use RefusesFarmer;

    public function store(FarmerBatchRequest $request, string $party): RedirectResponse
    {
        $farm = Farmers::find(CurrentBusiness::get(), $party);

        return $this->doing(function () use ($farm, $request, $party) {
            FarmerBatches::add($farm, $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.farmer_credits.show', $party)->with('success', __('farmer_credits.batch.added'));
        });
    }

    public function edit(string $batch): View
    {
        return view('farmer_credits::batch', ['batch' => FarmerBatches::find(CurrentBusiness::get(), $batch)]);
    }

    public function update(FarmerBatchRequest $request, string $batch): RedirectResponse
    {
        $row = FarmerBatches::find(CurrentBusiness::get(), $batch);
        FarmerBatches::change($row, $request->validated());

        return $this->back($row, 'changed');
    }

    public function move(FarmerBatchRequest $request, string $batch): RedirectResponse
    {
        $row = FarmerBatches::find(CurrentBusiness::get(), $batch);

        return $this->doing(function () use ($row, $request) {
            $v = $request->validated();
            FarmerBatches::move($row, ($v['sells_on'] ?? null) ?: null, ($v['collect_on'] ?? null) ?: null, (string) $v['reason'], (string) $request->user()->getKey());

            return $this->back($row, 'moved_to');
        });
    }

    public function sold(FarmerBatchRequest $request, string $batch): RedirectResponse
    {
        $row = FarmerBatches::find(CurrentBusiness::get(), $batch);

        return $this->doing(function () use ($row, $request) {
            $v = $request->validated();
            FarmerBatches::sold($row, (string) $v['sold_on'], ($v['collect_on'] ?? null) ?: null, (string) $request->user()->getKey());

            return $this->back($row, 'sold_set');
        });
    }

    public function close(string $batch): RedirectResponse
    {
        $row = FarmerBatches::find(CurrentBusiness::get(), $batch);

        return $this->doing(function () use ($row) {
            FarmerBatches::close($row, $row->closed_on === null);

            return $this->back($row, $row->closed_on === null ? 'opened' : 'closed');
        });
    }

    public function tie(Request $request, string $batch): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $row = FarmerBatches::find($business, $batch);
        $ids = $request->validate(['sales' => ['required', 'array', 'max:50'], 'sales.*' => ['required', 'uuid']], ['sales.required' => __('farmer_credits.errors.sales')])['sales'];

        return $this->doing(function () use ($business, $row, $ids, $request) {
            CreditSales::tie($business, $row, array_values($ids), (string) $request->user()->getKey());

            return $this->back($row, 'tied');
        });
    }

    public function untie(string $batch, string $voucher): RedirectResponse
    {
        $row = FarmerBatches::find(CurrentBusiness::get(), $batch);
        CreditSales::untie($row, $voucher);

        return $this->back($row, 'untied');
    }

    /** Goods on credit. */
    public function give(Request $request, string $party): View
    {
        $business = CurrentBusiness::get();
        $farm = Farmers::find($business, $party);
        $batches = $farm->batches()->whereNull('closed_on')->get()->mapWithKeys(fn (FarmerBatch $b) => [(string) $b->getKey() => $b->name.($b->collect_on ? ' ('.__('farmer_credits.batch.day_short', ['day' => Display::date($b->collect_on)]).')' : '')])->all();

        return view('farmer_credits::give', [
            'farm' => $farm, 'party' => $farm->party, 'batches' => $batches, 'batch' => is_string($request->query('batch')) ? $request->query('batch') : (count($batches) === 1 ? array_key_first($batches) : null), 'choices' => CreditSales::choices($business), 'lines' => (int) FarmerSettings::get('lines'),
            'accounts' => SalesBook::paymentAccounts($business), 'cash' => SalesBook::cashAccountId($business), 'owed' => SalesBook::receivable((string) $business->getKey(), $party), 'formKey' => (string) Str::uuid(), 'today' => Farmers::today(), 'vet' => FeedGood::query()->whereIn('kind', FeedGood::VET)->exists(), 'mayOver' => Access::allows('core.party.credit_limit.approve'),
        ]);
    }

    public function storeGive(GiveGoodsRequest $request, string $party): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $farm = Farmers::find($business, $party);

        return $this->doing(function () use ($business, $farm, $request, $party) {
            $data = $request->validated();
            $batch = $farm->batches()->find($data['batch_id']) ?? throw new FarmerException('batch', [], 'batch_id');
            $sale = CreditSales::give($business, $batch->setRelation('farm', $farm), $data, (string) $request->user()->getKey());

            return redirect()->route('panel.farmer_credits.show', $party)->with('success', __('farmer_credits.give.done', ['due' => Money::show((int) $sale->due_paisa), 'number' => $sale->number]));
        });
    }

    private function back(FarmerBatch $batch, string $said): RedirectResponse
    {
        return redirect()->route('panel.farmer_credits.show', $batch->farm->party_id)->with('success', __('farmer_credits.batch.'.$said, ['day' => Display::date($batch->collect_on)]));
    }
}
