<?php

namespace App\Modules\TravelBookings\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelBookings\Requests\StepRequest;
use App\Modules\TravelBookings\Support\BookingSettings;
use App\Modules\TravelBookings\Support\Payments;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M44.03 Money of a booking: an instalment and its receipt, money given back, the journey as income, and taking any of it back. Added by hand (batch 27). */
class BookingMoneyController extends Controller
{
    use Refuses;

    public function receive(StepRequest $request, TravelBooking $booking): RedirectResponse
    {
        return $this->step($request, $booking, fn () => Payments::receive($booking, $request->paisa('amount'), $request->text('account'), $request->text('day'), $request->text('key'), (string) $request->user()->getKey(), $request->text('note')));
    }

    public function back(StepRequest $request, TravelBooking $booking): RedirectResponse
    {
        return $this->step($request, $booking, fn () => Payments::giveBack($booking, $request->paisa('back'), $request->paisa('keep'), $request->text('account'), $request->text('day'), $request->text('key'), (string) $request->user()->getKey(), $request->text('reason')));
    }

    /** One voucher of this booking is taken back; the order is watched by BookingKeeper. */
    public function reverse(StepRequest $request, TravelBooking $booking, string $voucher): RedirectResponse
    {
        if (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner()) {
            return redirect()->route('panel.travel_bookings.show', $booking)->with('error', __('vouchers.owner_must_reverse'));
        }

        $row = Payments::all($booking)->findOrFail($voucher);

        return $this->doing(function () use ($request, $booking, $row) {
            Vouchers::reverse($row, $request->text('why'), (string) $request->user()->getKey());

            return redirect()->to(route('panel.travel_bookings.show', $booking).'#vouchers')->with('success', __('travel_bookings.done.reversed', ['number' => Display::digits((string) $row->number)]));
        }, route('panel.travel_bookings.show', $booking).'#vouchers', fn (string $f) => 'reverse_why');
    }

    /** "যাত্রার আয় হিসাবে তুলুন": bookings of a group that left and are not income yet. */
    public function income(Request $request, TravelGroup $group): RedirectResponse
    {
        $back = route('panel.travel_bookings.index', ['group' => $group->getKey()]);

        return $this->doing(function () use ($request, $group, $back) {
            $n = Payments::income($group, (string) $request->user()->getKey());

            return redirect()->to($back)->with('success', __($n > 0 ? 'travel_bookings.done.income' : 'travel_bookings.done.no_income', ['n' => Display::number($n)]));
        }, $back);
    }

    /** The receipt of one instalment. */
    public function receipt(Request $request, TravelBooking $booking, string $voucher): View
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);
        $row = Payments::all($booking)->where('voucher_type', 'travel_receipt')->with(['lines.account', 'creator:id,name'])->findOrFail($voucher);
        $papers = (array) BookingSettings::get('receipt_papers');
        $paper = in_array($request->query('paper'), $papers, true) ? (string) $request->query('paper') : (string) $papers[0];
        $booking->load(['operation', 'group.package', 'party', 'dues']);
        $layout = PrintLayout::for($business, 'receipt', null, $paper);

        return view('travel_bookings::print.receipt', [
            'layout' => $layout, 'title' => __('travel_bookings.receipt.title', [], $layout['language']), 'docNumber' => (string) $row->number, 'docDate' => $row->voucher_date->format('d/m/Y'), 'booking' => $booking, 'voucher' => $row, 'money' => Payments::of($booking), 'paper' => $paper, 'papers' => $papers,
            'licence' => TravelSettings::licenceText($business, 'agency'), 'reversed' => $row->status !== Voucher::POSTED,
        ]);
    }

    private function step(StepRequest $request, TravelBooking $booking, \Closure $do): RedirectResponse
    {
        return $this->doing(function () use ($request, $booking, $do) {
            $do();

            return redirect()->to(route('panel.travel_bookings.show', $booking).'#dues')->with('success', __('travel_bookings.done.'.$request->form()));
        }, route('panel.travel_bookings.show', $booking).'#'.$request->form(), fn (string $f) => $request->box($f));
    }
}
