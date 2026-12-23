<?php

namespace App\Modules\AirTickets\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AirTickets\Models\AirTicket;
use App\Modules\AirTickets\Models\AirTicketEvent;
use App\Modules\AirTickets\Requests\AirTicketSaleRequest;
use App\Modules\AirTickets\Requests\TicketChangeRequest;
use App\Modules\AirTickets\Requests\TicketReasonRequest;
use App\Modules\AirTickets\Requests\TicketRefundRequest;
use App\Modules\AirTickets\Support\TicketChanges;
use App\Modules\AirTickets\Support\TicketException;
use App\Modules\AirTickets\Support\TicketMoney;
use App\Modules\AirTickets\Support\Tickets;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M44.04 A ticket void, given back or on other days, and taking the last of these back. Added by hand (batch 27). */
class TicketChangeController extends Controller
{
    use SaysNo;

    public function void(TicketReasonRequest $request, AirTicket $airTicket): RedirectResponse
    {
        return $this->trying(function () use ($request, $airTicket) {
            $back = Tickets::void($airTicket, (string) $request->validated('reason'), (bool) $request->validated('mistake'), (string) $request->user()->getKey());

            return redirect()->route('panel.air_tickets.show', $airTicket->sale_id)->with('success', __('air_tickets.done.void').($back > 0 ? ' '.__('air_tickets.done.hand_back', ['sum' => Money::show($back)]) : ''));
        });
    }

    /** Page one: the sums are typed. With sums in the address (page two) they are shown line by line, and only then written. */
    public function refund(Request $request, AirTicket $airTicket): View|RedirectResponse
    {
        abort_if($airTicket->isVoid(), 404);
        $business = CurrentBusiness::get();
        $airTicket->load(['sale.party', 'sale.airline', 'events']);
        $sums = null;
        $refused = null;

        if ($request->hasAny(['airline', 'charge', 'own']) && ! $request->session()->hasOldInput()) {
            $typed = $this->typed($request, ['airline', 'charge', 'own']);

            try {
                $sums = $typed === null ? null : TicketChanges::reckon($airTicket, ...$typed);
            } catch (TicketException $e) {
                $refused = $e;
            }
        }

        $due = TicketMoney::due($business, $airTicket->sale->party_id);

        return view('air_tickets::refund', [
            'ticket' => $airTicket, 'sale' => $airTicket->sale, 'sums' => $sums, 'refused' => $refused, 'typed' => $request->only(['airline', 'charge', 'own', 'part']), 'due' => $due,
            'now' => TicketChanges::sums($airTicket), 'cost' => Access::allows('service.travel.ticket.cost'),
            // What he owes goes down first; without an account all of it is money.
            'money' => $sums === null ? 0 : max(0, $sums['customer_paisa'] - $due), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => SalesBook::cashAccountId($business), 'key' => (string) old('form_key', Str::uuid()),
        ]);
    }

    public function storeRefund(TicketRefundRequest $request, AirTicket $airTicket): RedirectResponse
    {
        return $this->trying(function () use ($request, $airTicket) {
            $event = TicketChanges::refund($airTicket, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.air_tickets.show', $airTicket->sale_id)->with('success', __('air_tickets.done.refund', ['sum' => Money::show($event->customer_paisa)]));
        });
    }

    public function change(AirTicket $airTicket): View
    {
        abort_if($airTicket->isVoid() || $airTicket->state === AirTicket::REFUNDED, 404);
        $business = CurrentBusiness::get();

        return view('air_tickets::change', ['ticket' => $airTicket->load(['sale.party', 'sale.airline']), 'sale' => $airTicket->sale, 'accounts' => SalesBook::paymentAccounts($business), 'cash' => SalesBook::cashAccountId($business), 'key' => (string) old('form_key', Str::uuid())]);
    }

    public function storeChange(TicketChangeRequest $request, AirTicket $airTicket): RedirectResponse
    {
        return $this->trying(function () use ($request, $airTicket) {
            $done = TicketChanges::change($airTicket, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.air_tickets.show', $airTicket->sale_id)->with('success', __('air_tickets.done.change').($done['change_paisa'] > 0 ? ' '.__('pos.change_line', ['change' => Money::show($done['change_paisa'])]) : ''));
        });
    }

    public function undo(TicketReasonRequest $request, AirTicketEvent $airTicketEvent): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->trying(function () use ($request, $airTicketEvent) {
            TicketChanges::undo($airTicketEvent, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.air_tickets.show', $airTicketEvent->ticket->sale_id)->with('success', __('air_tickets.done.undone'));
        });
    }

    /** Sums out of the address, Bangla digits too, or null when one is no sum of money. @param list<string> $keys @return list<int>|null */
    private function typed(Request $request, array $keys): ?array
    {
        $out = [];

        foreach ($keys as $key) {
            $value = str_replace([',', ' '], '', BanglaInput::digits(is_string($request->query($key)) ? $request->query($key) : ''));

            if ($value !== '' && ! preg_match('/^\d{1,10}(\.\d{1,2})?$/', $value)) {
                return null;
            }

            $out[] = AirTicketSaleRequest::paisa($value);
        }

        return $out;
    }
}
