<?php

namespace App\Modules\Complaints\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Requests\ComplaintMessageRequest;
use App\Modules\Complaints\Requests\ComplaintOpenRequest;
use App\Modules\Complaints\Requests\ServiceComplaintRequest;
use App\Modules\Complaints\Support\ComplaintAccess;
use App\Modules\Complaints\Support\ComplaintException;
use App\Modules\Complaints\Support\ComplaintPhotos;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\Complaints\Support\ComplaintSettings;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ShopOrders\Support\OrderAccess;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/**
 * M20.01 The one who complains: about a part of their order (a visitor as
 * well, OrderAccess), or with an account about something else. Added by hand
 * (batch 15).
 */
class BuyerComplaintController extends Controller
{
    /** "আমার অভিযোগ": everything this account complained about, and a form for what is not about an order. */
    public function index(Request $request): View
    {
        return view('complaints::site.index', [
            'complaints' => Complaint::query()->where('user_id', $request->user()->getKey())->with(['order.shopOrder', 'business', 'booking'])->orderByDesc('opened_at')->orderByDesc('number')
                ->paginate((int) ComplaintSettings::get('per_page')),
        ]);
    }

    public function store(ComplaintOpenRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $complaint = Complaints::openOther($user, (string) $request->validated('kind'), $request->words(), $request->photos());
        } catch (ComplaintException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('complaints.show', $complaint->number)->with('status', __('complaint.done.opened', ['number' => $complaint->number]));
    }

    public function storeForOrder(ComplaintOpenRequest $request, string $number, string $part): RedirectResponse
    {
        $row = OrderAccess::part($number, $part);

        try {
            $complaint = Complaints::openForOrder($row, (string) $request->validated('kind'), $request->words(), $request->photos(), $request->user()?->getKey());
        } catch (ComplaintException $e) {
            return redirect()->to(route('shop.order', $number).'#'.$part)->withInput()->withErrors(['order' => $e->userMessage()]);
        }

        return redirect()->route('complaints.show', $complaint->number)->with('status', __('complaint.done.opened', ['number' => $complaint->number]));
    }

    /** About a service this account booked (M81.15). */
    public function storeForService(ServiceComplaintRequest $request, string $number): RedirectResponse
    {
        $booking = ServiceBooking::query()->where('user_id', $request->user()->getKey())->where('number', $number)->firstOrFail();

        try {
            $complaint = Complaints::openForService($booking, (string) $request->validated('kind'), $request->words(), $request->photos(), (string) $request->user()->getKey(), $request->validated('provider'));
        } catch (ComplaintException $e) {
            return redirect()->to(route('services.booking', $number).'#complaint')->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('complaints.show', $complaint->number)->with('status', __('complaint.done.opened', ['number' => $complaint->number]));
    }

    public function show(string $complaint): Response
    {
        $row = ComplaintAccess::find($complaint);

        return response()->view('complaints::site.show', [
            'complaint' => $row,
            'messages' => $row->messages()->with('photos')->get(),
            'mayReopen' => $row->isBy(Complaint::BUYER) && Complaints::mayReopen($row),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function write(ComplaintMessageRequest $request, string $complaint): RedirectResponse
    {
        return $this->act($complaint, 'sent', fn (Complaint $row) => Complaints::write($row, Complaint::BUYER, $request->words(), $request->photos(), $request->user()?->getKey()));
    }

    public function askHelp(Request $request, string $complaint): RedirectResponse
    {
        return $this->act($complaint, 'asked_help', fn (Complaint $row) => Complaints::askHelp($row, $request->user()?->getKey()));
    }

    public function solve(Request $request, string $complaint): RedirectResponse
    {
        return $this->act($complaint, 'solved', fn (Complaint $row) => Complaints::solve($row, $request->user()?->getKey()));
    }

    public function reopen(ComplaintMessageRequest $request, string $complaint): RedirectResponse
    {
        return $this->act($complaint, 'reopened', fn (Complaint $row) => Complaints::reopen($row, Complaint::BUYER, $request->words(), $request->user()?->getKey()));
    }

    public function photo(string $complaint, string $photo): FileResponse
    {
        return ComplaintPhotos::show((string) ComplaintAccess::find($complaint)->getKey(), $photo);
    }

    private function act(string $number, string $done, Closure $step): RedirectResponse
    {
        $row = ComplaintAccess::find($number);
        $to = redirect()->route('complaints.show', $row->number);

        try {
            $step($row);
        } catch (ComplaintException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('status', __('complaint.done.'.$done, ['number' => $row->number]));
    }
}
