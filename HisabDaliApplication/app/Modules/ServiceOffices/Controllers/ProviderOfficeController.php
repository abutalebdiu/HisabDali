<?php

namespace App\Modules\ServiceOffices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Support\BillException;
use App\Modules\ServiceOffices\Models\OfficePayment;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceOffices\Requests\OfficeTakeRequest;
use App\Modules\ServiceOffices\Requests\OfficeTermRequest;
use App\Modules\ServiceOffices\Requests\OfficeWhyRequest;
use App\Modules\ServiceOffices\Support\OfficeException;
use App\Modules\ServiceOffices\Support\OfficeMonthly;
use App\Modules\ServiceOffices\Support\OfficePays;
use App\Modules\ServiceOffices\Support\OfficeRules;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** M81.16 Offices that booked this provider (/panel/service_offices): their open bills together, money taken for several at once, and whether they may pay monthly. Nothing of an office that never asked it (404). Added by hand (batch 48). */
class ProviderOfficeController extends Controller
{
    public function index(): View
    {
        $id = (string) CurrentBusiness::get()->getKey();
        $offices = OfficeMonthly::officesOf($id)->orderBy('name')->orderBy('id')->paginate((int) OfficeRules::get('per_page'));
        $open = ServiceBill::query()->with('booking')->where('business_id', $id)->whereIn('state', ServiceBill::OPEN)->whereHas('booking', fn ($q) => $q->whereIn('service_office_id', $offices->modelKeys()))->get()
            ->groupBy(fn (ServiceBill $b) => (string) $b->booking->service_office_id)->map(fn ($g) => ['count' => $g->count(), 'left' => (int) $g->sum(fn (ServiceBill $b) => $b->left())]);

        return view('service_offices::panel.index', ['offices' => $offices, 'open' => $open, 'terms' => \App\Modules\ServiceOffices\Models\OfficeTerm::query()->where('business_id', $id)->whereIn('service_office_id', $offices->modelKeys())->get()->keyBy(fn ($t) => (string) $t->service_office_id)]);
    }

    public function show(string $office): View
    {
        [$id, $row] = $this->office($office);

        return view('service_offices::panel.show', [
            'row' => $row, 'bills' => OfficePays::openAt($id, $office)->with(['booking.officePlace'])->get(), 'term' => $term = OfficeMonthly::of($id, $office), 'standing' => $term === null ? 0 : OfficeMonthly::open($term),
            'payments' => OfficePayment::query()->withCount('shares')->where('business_id', $id)->where('service_office_id', $office)->orderByDesc('taken_at')->limit(20)->get(),
        ]);
    }

    public function take(OfficeTakeRequest $request, string $office): RedirectResponse
    {
        [$id, $row] = $this->office($office);

        return $this->act($office, fn () => OfficePays::take($id, $row, (string) $request->validated('method'), $request->paisa(), $request->validated('reference'), (string) $request->validated('form_key'), (string) $request->user()->getKey()), __('service_offices.done.paid'));
    }

    public function undo(OfficeWhyRequest $request, string $office, string $payment): RedirectResponse
    {
        [$id] = $this->office($office);
        OfficePayment::query()->where('service_office_id', $office)->where('business_id', $id)->findOrFail($payment);

        return $this->act($office, fn () => OfficePays::undo($id, $payment, (string) $request->validated('why'), (string) $request->user()->getKey()), __('service_offices.done.unpaid'));
    }

    public function receipt(string $office, string $payment): Response
    {
        [$id, $row] = $this->office($office);

        return response()->view('service_offices::site.receipt', ['office' => $row, 'payment' => OfficePayment::query()->with('shares.bill.booking')->where('service_office_id', $office)->where('business_id', $id)->findOrFail($payment), 'back' => route('panel.service_offices.show', $office)])->header('Cache-Control', 'no-store, private');
    }

    public function monthly(OfficeTermRequest $request, string $office): RedirectResponse
    {
        [$id, $row] = $this->office($office);

        return $this->act($office, fn () => OfficeMonthly::offer($id, $row, $request->paisa(), (int) $request->validated('pay_day'), $request->user()), __('service_offices.done.offered'));
    }

    public function stop(string $office): RedirectResponse
    {
        [$id, $row] = $this->office($office);

        return $this->act($office, fn () => OfficeMonthly::stop($row, $id), __('service_offices.done.monthly_off'));
    }

    /** @return array{0: string, 1: ServiceOffice} */
    private function office(string $office): array
    {
        $id = (string) CurrentBusiness::get()->getKey();

        return [$id, OfficeMonthly::officesOf($id)->findOrFail($office)];
    }

    private function act(string $office, Closure $do, string $done): RedirectResponse
    {
        $back = redirect()->route('panel.service_offices.show', $office);

        try {
            $do();
        } catch (OfficeException|BillException $e) {
            // A key that belongs to something else is not sent again.
            return $back->withInput($e->reason === 'again' ? request()->except('form_key') : null)->withErrors([$e->field => $e->userMessage()]);
        }

        return $back->with('success', $done);
    }
}
