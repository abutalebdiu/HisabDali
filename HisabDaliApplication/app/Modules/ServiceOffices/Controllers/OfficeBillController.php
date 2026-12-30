<?php

namespace App\Modules\ServiceOffices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBills\Controllers\BillPaper;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceOffices\Models\OfficePayment;
use App\Modules\ServiceOffices\Models\OfficeTerm;
use App\Modules\ServiceOffices\Support\OfficeBills;
use App\Modules\ServiceOffices\Support\OfficeBooks;
use App\Modules\ServiceOffices\Support\OfficeMonthly;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as Sent;

/** M81.16 Bills of an office for who pays or manages: the list, the account of a month on paper and in Excel, receipts, paying monthly, into the own books. Added by hand (batch 48). */
class OfficeBillController extends Controller
{
    use Office;

    public function index(Request $request, string $office): Response
    {
        [$row] = $this->office($request, $office, 'pay,manage');
        $doc = OfficeBills::of($row, $this->asked($request));

        return $this->page('bills', $doc + ['choices' => OfficeBills::choices($row), 'entries' => OfficeBills::entries($doc['rows']), 'differs' => OfficeBooks::off($row), 'terms' => OfficeTerm::query()->with('business')->where('service_office_id', $office)->whereIn('state', [OfficeTerm::OFFERED, OfficeTerm::ON])->get(),
            'payments' => OfficePayment::query()->where('service_office_id', $office)->orderByDesc('taken_at')->limit(10)->get()]);
    }

    public function paper(Request $request, string $office): Response
    {
        [$row] = $this->office($request, $office, 'pay,manage');

        return $this->page('paper', OfficeBills::of($row, $this->asked($request)));
    }

    public function excel(Request $request, string $office): Sent
    {
        [$row] = $this->office($request, $office, 'pay,manage');

        return OfficeBills::excel($row, $request->user(), OfficeBills::of($row, $this->asked($request)));
    }

    /** One bill, the paper everybody has. */
    public function bill(Request $request, string $office, string $bill): Response
    {
        $this->office($request, $office, 'pay,manage');
        $row = ServiceBill::query()->whereHas('booking', fn ($q) => $q->where('service_office_id', $office))->findOrFail($bill);

        return BillPaper::show($row, route('account.service_offices.bills', $office));
    }

    public function receipt(Request $request, string $office, string $payment): Response
    {
        $this->office($request, $office, 'pay,manage');

        return $this->page('receipt', ['payment' => OfficePayment::query()->with('shares.bill.booking')->where('service_office_id', $office)->findOrFail($payment), 'back' => route('account.service_offices.bills', $office)]);
    }

    public function write(Request $request, string $office, string $bill): RedirectResponse
    {
        [$row] = $this->office($request, $office, 'pay,manage');

        return $this->act(fn () => OfficeBooks::write($request->user(), $row, $bill), __('service_offices.done.written'), url()->previousPath() === '/account/service_offices/'.$office.'/bills' ? url()->previous() : route('account.service_offices.bills', $office));
    }

    /** The expense gets the sum the bill was really paid with (batch 51). */
    public function right(Request $request, string $office, string $bill): RedirectResponse
    {
        [$row] = $this->office($request, $office, 'pay,manage');
        $seen = $request->input('seen');

        return $this->act(fn () => OfficeBooks::right($request->user(), $row, $bill, is_string($seen) && ctype_digit($seen) ? (int) $seen : -1), __('service_offices.done.righted'), route('account.service_offices.bills', $office));
    }

    public function agree(Request $request, string $office, string $business): RedirectResponse
    {
        [$row] = $this->office($request, $office, 'pay,manage');
        $seen = $request->input('seen');

        return $this->act(fn () => OfficeMonthly::agree($request->user(), $row, $business, is_string($seen) ? $seen : ''), __('service_offices.done.monthly_on'), route('account.service_offices.bills', $office));
    }

    public function stop(Request $request, string $office, string $business): RedirectResponse
    {
        [$row] = $this->office($request, $office, 'pay,manage');

        return $this->act(fn () => OfficeMonthly::stop($row, $business, $request->user()), __('service_offices.done.monthly_off'), route('account.service_offices.bills', $office));
    }

    /** @return array{month: ?string, place: ?string, provider: ?string, person: ?string, open: bool} */
    private function asked(Request $request): array
    {
        $id = fn (string $key) => is_string($request->query($key)) && Str::isUuid($request->query($key)) ? (string) $request->query($key) : null;
        $month = $request->query('month');
        $good = is_string($month) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month) === 1;

        return ['month' => $month === 'all' ? null : ($good ? $month : now('Asia/Dhaka')->format('Y-m')), 'place' => $id('place'), 'provider' => $id('provider'), 'person' => $id('person'), 'open' => $request->query('open') === '1'];
    }
}
