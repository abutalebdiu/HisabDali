<?php

namespace App\Modules\Rentals\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Rentals\Requests\ReverseRequest;
use App\Modules\Rentals\Requests\StepRequest;
use App\Modules\Rentals\Support\Profit;
use App\Modules\Rentals\Support\RentalBooks;
use App\Modules\Rentals\Support\RentalMoney;
use App\Modules\Rentals\Support\RentalSettings;
use App\Modules\Vat\Support\VatSettings;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M39.03 Money of a rental: advance and rent, the deposit, the bill and its paper, costs, and taking any of it back. Added by hand (batch 24). */
class RentalMoneyController extends Controller
{
    use Refuses;

    public function receive(StepRequest $request, Rental $rental): RedirectResponse
    {
        return $this->step($request, $rental, fn () => RentalBooks::receive($rental, (int) $request->paisa('amount'), $request->text('account'), $request->text('day'), $request->text('key'), (string) $request->user()->getKey(), $request->text('note')));
    }

    public function deposit(StepRequest $request, Rental $rental): RedirectResponse
    {
        return $this->step($request, $rental, fn () => RentalBooks::takeDeposit($rental, (int) $request->paisa('amount'), $request->text('account'), $request->text('day'), $request->text('key'), (string) $request->user()->getKey(), $request->text('note')));
    }

    public function bill(StepRequest $request, Rental $rental): RedirectResponse
    {
        return $this->step($request, $rental, fn () => RentalBooks::bill($rental, $request->text('day'), $request->text('key'), (string) $request->user()->getKey()));
    }

    public function depositBack(StepRequest $request, Rental $rental): RedirectResponse
    {
        return $this->step($request, $rental, fn () => RentalBooks::depositBack($rental, $request->paisa('taken') ?? 0, $request->paisa('cash') ?? 0, $request->text('account'), $request->text('day'), $request->text('key'), (string) $request->user()->getKey(), $request->text('note')));
    }

    public function refund(StepRequest $request, Rental $rental): RedirectResponse
    {
        return $this->step($request, $rental, fn () => RentalBooks::refund($rental, (int) $request->paisa('amount'), $request->text('account'), $request->text('day'), $request->text('key'), (string) $request->user()->getKey(), $request->text('note')));
    }

    public function cost(StepRequest $request, Rental $rental): RedirectResponse
    {
        return $this->step($request, $rental, fn () => Profit::cost($rental, $request->text('heading'), (int) $request->paisa('amount'), $request->text('account'), $request->text('day'), $request->text('key'), (string) $request->user()->getKey(), $request->text('note')));
    }

    /** One voucher of this rental is taken back; the order is watched by RentalKeeper. */
    public function reverse(ReverseRequest $request, Rental $rental, string $voucher): RedirectResponse
    {
        if (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner()) {
            return redirect()->route('panel.rentals.show', $rental)->with('error', __('vouchers.owner_must_reverse'));
        }

        $row = RentalBooks::all($rental)->findOrFail($voucher);

        return $this->doing(function () use ($request, $rental, $row) {
            Vouchers::reverse($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->to(route('panel.rentals.show', $rental).'#vouchers')->with('success', __('rentals.done.reversed', ['number' => Display::digits($row->number)]));
        }, route('panel.rentals.show', $rental).'#vouchers', fn (string $f) => 'reason');
    }

    /** The bill on paper, or before it is made what it would come to. */
    public function printBill(Request $request, Rental $rental): View
    {
        $business = CurrentBusiness::get();
        $settings = RentalSettings::of($business);
        $paper = in_array($request->query('paper'), RentalSettings::PAPERS, true) ? (string) $request->query('paper') : $settings['paper'];
        $layout = PrintLayout::for($business, 'receipt', null, $paper);
        $rental->load(['operation', 'asset', 'party', 'charges', 'invoice', 'driver.party']);

        return view('rentals::rentals.bill', [
            'layout' => $layout, 'title' => __($rental->isBilled() ? 'rentals.bill.title' : 'rentals.bill.draft', [], $layout['language']), 'docNumber' => $rental->isBilled() ? (string) $rental->invoice->number : $rental->code(), 'docDate' => ($rental->invoice?->voucher_date ?? now('Asia/Dhaka'))->format('d/m/Y'),
            'rental' => $rental, 'money' => RentalMoney::of($rental), 'paper' => $paper, 'papers' => RentalSettings::PAPERS, 'note' => $settings['bill_note'], 'vat' => VatSettings::own($business)['enabled'],
        ]);
    }

    /** @param \Closure(): Voucher $do */
    private function step(StepRequest $request, Rental $rental, \Closure $do): RedirectResponse
    {
        return $this->doing(function () use ($request, $rental, $do) {
            $voucher = $do();

            return redirect()->route('panel.rentals.show', $rental)->with('success', __($voucher->wasRecentlyCreated ? 'rentals.done.'.$request->form() : 'rentals.done.written_before', ['number' => Display::digits($voucher->number), 'amount' => Money::show((int) $voucher->total_paisa)]));
        }, route('panel.rentals.show', $rental).'#'.$request->form(), fn (string $f) => $request->box(['account_id' => 'account', 'reason' => 'day'][$f] ?? $f));
    }
}
