<?php

namespace App\Modules\ServicePlans\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addresses\Support\Addresses;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceOffices\Support\OfficeRequests;
use App\Modules\ServicePlans\Models\ContractVisit;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Modules\ServicePlans\Requests\AskContractRequest;
use App\Modules\ServicePlans\Requests\ContractReasonRequest;
use App\Modules\ServicePlans\Requests\ContractVisitRequest;
use App\Modules\ServicePlans\Support\ContractException;
use App\Modules\ServicePlans\Support\ContractRules;
use App\Modules\ServicePlans\Support\Contracts;
use App\Modules\ServicePlans\Support\ContractVisits;
use App\Modules\ServicePlans\Support\Plans;
use App\Modules\ServiceProviders\Support\Availability;
use App\Modules\Storefront\Support\BuyerArea;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M81.16 Yearly contracts for the buyer: the page of a package with the request (/services/plans/{id}), and one's own contracts (/account/service_contracts). Added by hand (batch 48). */
class BuyerContractController extends Controller
{
    /** The page asks itself again (GET n, saved) for another number of units or another address. */
    public function plan(Request $request, string $plan): Response
    {
        $plan = Plans::find($plan) ?? abort(404);
        $user = $request->user();
        $query = fn (string $key) => is_scalar($request->query($key)) ? trim((string) BanglaInput::digits((string) $request->query($key))) : '';
        $n = max(1, min((int) ContractRules::get('units_max'), (int) (old('n') ?? $query('n')) ?: 1));
        $addresses = collect(Addresses::of($user));
        $home = $addresses->firstWhere('id', $query('saved')) ?? $addresses->first();
        $office = OfficeRequests::place($user, old('for') ?? $request->query('for'));

        return response()->view('service_plans::site.plan', [
            'plan' => $plan, 'n' => $n, 'total' => $plan->unitPaisa($n) * $n, 'addresses' => $addresses, 'saved' => $home['id'] ?? null, 'office' => $office, 'months' => self::months(), 'taking' => (bool) ServiceSettings::get('open'),
            'district' => $home['district'] ?? BuyerArea::district() ?? $plan->provider->district, 'upazila' => $home['upazila'] ?? BuyerArea::upazila(), 'line' => $home['line'] ?? null, 'formKey' => (string) Str::uuid(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function ask(AskContractRequest $request, string $plan): RedirectResponse
    {
        $row = Plans::find($plan) ?? abort(404);

        try {
            $place = $request->officePlace();
            $c = Contracts::ask($request->user(), $row, $request->details() + ['office_place' => $place === null ? null : (string) $place->getKey()], $place?->office);
        } catch (ContractException $e) {
            return redirect()->route('services.plan', array_filter([$plan, 'n' => $request->validated('n'), 'for' => $request->officePlace()?->getKey()]))->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('account.service_contracts.show', $c->number)->with('status', __('service_contracts.done.asked'));
    }

    public function index(Request $request): View
    {
        return view('service_plans::site.index', ['rows' => Contracts::readBy($request->user())->with(['visits', 'payments'])
            ->orderByRaw("case state when 'active' then 0 when 'asked' then 1 else 2 end")->orderByDesc('created_at')->paginate((int) ContractRules::get('per_page'))]);
    }

    public function show(Request $request, string $number): View
    {
        $c = self::find($request, $number);

        return view('service_plans::site.show', ['c' => $c, 'renew' => Contracts::mayRenew($c) && $c->service_plan_id !== null && Plans::find((string) $c->service_plan_id) !== null, 'renewal' => $c->renewals()->first()]);
    }

    public function takeBack(Request $request, string $number): RedirectResponse
    {
        return $this->act($number, 'taken_back', fn () => Contracts::takeBack($request->user(), $number));
    }

    public function end(ContractReasonRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'ended', fn () => Contracts::end(Contracts::own($request->user(), $number), 'buyer', (string) $request->validated('reason'), $request->user()));
    }

    public function agree(Request $request, string $number): RedirectResponse
    {
        $seen = (int) $request->validate(['seen' => ['required', 'integer', 'min:0']])['seen'];

        return $this->act($number, 'back_agreed', fn () => Contracts::agreeBack($request->user(), $number, $seen));
    }

    /** Pick a free day of that provider for a visit that is due (?visit=), or for a free call-out. */
    public function visit(Request $request, string $number): View
    {
        $c = self::find($request, $number);
        $c->isActive() && $c->provider !== null || abort(404);
        $visit = is_string($request->query('visit')) ? $c->visits->first(fn (ContractVisit $v) => (string) $v->getKey() === $request->query('visit')) : null;
        $visit === null ? ($c->calloutsLeft() > 0 || abort(404)) : ($visit->isOpen() || abort(404));
        $from = max($c->starts_on->toDateString(), $visit?->due_month->toDateString() ?? '');
        $days = collect(Availability::freeDays($c->provider))->filter(fn ($slots, $day) => $day >= $from && $day <= $c->ends_on->toDateString())->all();

        return view('service_plans::site.visit', ['c' => $c, 'visit' => $visit, 'days' => $days, 'from' => $from, 'formKey' => (string) Str::uuid()]);
    }

    public function book(ContractVisitRequest $request, string $number): RedirectResponse
    {
        try {
            $booking = ContractVisits::book($request->user(), $number, $request->validated('visit'), $request->safe()->only(['day', 'slot', 'words', 'form_key']));
        } catch (ContractException|BookingException $e) {
            return redirect()->route('account.service_contracts.visit', array_filter([$number, 'visit' => $request->validated('visit')]))->withInput()->withErrors(['when' => $e->userMessage()]);
        }

        return redirect()->route('services.booking', $booking->number)->with('status', __('service_booking.sent'));
    }

    /** What a renewal would change, before the one press. */
    public function renewal(Request $request, string $number): View
    {
        $c = self::find($request, $number);
        Contracts::mayRenew($c) || abort(404);
        $plan = $c->service_plan_id === null ? null : Plans::find((string) $c->service_plan_id);
        abort_if($plan === null, 404);

        return view('service_plans::site.renew', ['c' => $c, 'plan' => $plan, 'total' => $plan->unitPaisa($c->units_count) * $c->units_count, 'difference' => Contracts::difference($c, $plan), 'formKey' => (string) Str::uuid()]);
    }

    public function renew(Request $request, string $number): RedirectResponse
    {
        $data = $request->validate(['seen' => ['required', 'integer', 'min:1'], 'form_key' => ['required', 'uuid']]);

        try {
            $new = Contracts::renew($request->user(), $number, (int) $data['seen'], $data['form_key']);
        } catch (ContractException $e) {
            return redirect()->route('account.service_contracts.show', $number)->withErrors(['contract' => $e->userMessage()]);
        }

        return redirect()->route('account.service_contracts.show', $new->number)->with('status', __('service_contracts.done.asked'));
    }

    public function print(Request $request, string $number): Response
    {
        return ContractPaper::contract(self::find($request, $number), route('account.service_contracts.show', $number));
    }

    public function receipt(Request $request, string $number, string $payment): Response
    {
        return ContractPaper::receipt(self::find($request, $number), $payment, route('account.service_contracts.show', $number));
    }

    private function act(string $number, string $done, Closure $do): RedirectResponse
    {
        $page = redirect()->route('account.service_contracts.show', $number);

        try {
            $do();
        } catch (ContractException $e) {
            return $page->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $page->with('status', __('service_contracts.done.'.$done));
    }

    private static function find(Request $request, string $number): ServiceContract
    {
        return Contracts::readBy($request->user())->where('number', $number)->with(['units', 'visits.booking', 'payments', 'provider', 'business.owner', 'user'])->firstOrFail();
    }

    /** The months a first visit can be wished for: "2027-01" => words. @return array<string, string> */
    private static function months(): array
    {
        $first = CarbonImmutable::now('Asia/Dhaka')->startOfMonth();

        return collect(range(0, (int) ContractRules::get('months_ahead') - 1))->mapWithKeys(fn (int $i) => [($m = $first->addMonths($i))->format('Y-m') => ContractVisits::month($m)])->all();
    }
}
