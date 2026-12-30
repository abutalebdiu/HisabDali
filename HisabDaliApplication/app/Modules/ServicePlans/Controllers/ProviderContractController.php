<?php

namespace App\Modules\ServicePlans\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SalesException;
use App\Modules\ServiceBooks\Support\BooksSettings;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Modules\ServicePlans\Requests\ContractBackRequest;
use App\Modules\ServicePlans\Requests\ContractPaymentRequest;
use App\Modules\ServicePlans\Requests\ContractReasonRequest;
use App\Modules\ServicePlans\Support\ContractException;
use App\Modules\ServicePlans\Support\ContractLists;
use App\Modules\ServicePlans\Support\ContractMoney;
use App\Modules\ServicePlans\Support\ContractRules;
use App\Modules\ServicePlans\Support\Contracts;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** M81.16 Yearly contracts for the provider (/panel/service_contracts): the lists, one contract, yes and no, money taken, an early end and what goes back. Added by hand (batch 48). */
class ProviderContractController extends Controller
{
    public function index(Request $request): View
    {
        $business = (string) CurrentBusiness::id();
        $counts = ContractLists::counts($business);
        $tab = in_array($request->query('show'), ContractLists::TABS, true) ? (string) $request->query('show') : ($counts['asked'] > 0 ? 'asked' : 'running');

        return view('service_plans::panel.index', ['tab' => $tab, 'counts' => $counts, 'owed' => ContractLists::owed($business),
            'rows' => ContractLists::of($tab, $business)->with(['visits', 'payments'])->paginate((int) ContractRules::get('per_page'))->withQueryString()]);
    }

    public function show(string $number): View
    {
        $c = self::find($number);

        return view('service_plans::panel.show', ['c' => $c, 'difference' => $c->renewedFrom === null ? null : self::before($c), 'methods' => BooksSettings::METHODS]);
    }

    public function accept(Request $request, string $number): RedirectResponse
    {
        return $this->act($number, 'accepted', fn () => Contracts::accept((string) CurrentBusiness::id(), $number, $request->user()));
    }

    public function refuse(ContractReasonRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'refused', fn () => Contracts::refuse((string) CurrentBusiness::id(), $number, $request->user(), (string) $request->validated('reason')));
    }

    public function take(ContractPaymentRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'taken', fn () => ContractMoney::take((string) CurrentBusiness::id(), $number, $request->details(), $request->user()));
    }

    public function undo(ContractReasonRequest $request, string $number, string $payment): RedirectResponse
    {
        return $this->act($number, 'undone', fn () => ContractMoney::undo((string) CurrentBusiness::id(), $number, $payment, (string) $request->validated('reason'), $request->user()));
    }

    public function end(ContractReasonRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'ended', fn () => Contracts::end(Contracts::asked((string) CurrentBusiness::id(), $number), 'provider', (string) $request->validated('reason'), $request->user()));
    }

    public function back(ContractBackRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'back_offered', fn () => Contracts::offerBack((string) CurrentBusiness::id(), $number, Money::toPaisa((string) $request->validated('back'))));
    }

    public function give(Request $request, string $number): RedirectResponse
    {
        $method = (string) $request->validate(['method' => ['required', 'string', Rule::in(BooksSettings::METHODS)]], attributes: (array) __('service_contracts.fields'))['method'];

        return $this->act($number, 'back_given', fn () => Contracts::giveBack((string) CurrentBusiness::id(), $number, $method, $request->user()));
    }

    public function undoBack(ContractReasonRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'undone', fn () => ContractMoney::undoBack((string) CurrentBusiness::id(), $number, (string) $request->validated('reason'), $request->user()));
    }

    public function print(string $number): Response
    {
        return ContractPaper::contract(self::find($number), route('panel.service_contracts.show', $number));
    }

    public function receipt(string $number, string $payment): Response
    {
        return ContractPaper::receipt(self::find($number), $payment, route('panel.service_contracts.show', $number));
    }

    private function act(string $number, string $done, Closure $do): RedirectResponse
    {
        $page = redirect()->route('panel.service_contracts.show', $number);

        try {
            $do();
        } catch (ContractException $e) {
            return $page->withInput()->withErrors([$e->field => $e->userMessage()]);
        } catch (Throwable $e) {
            $words = $e instanceof HttpExceptionInterface || $e instanceof ModelNotFoundException ? null : ($e instanceof SalesException ? $e->userMessage() : Vouchers::message($e));

            return $words === null ? throw $e : $page->withInput()->withErrors(['contract' => $words]);
        }

        return $page->with('success', __('service_contracts.done.'.$done));
    }

    private static function find(string $number): ServiceContract
    {
        return ServiceContract::query()->with(['units', 'visits.booking', 'payments.taker', 'user', 'renewedFrom', 'provider'])->findOrFail(Contracts::asked((string) CurrentBusiness::id(), $number));
    }

    /** What is another than in the contract it renews. @return array<string, array{0: mixed, 1: mixed}> */
    private static function before(ServiceContract $c): array
    {
        $old = (array) $c->renewedFrom->terms + ['price' => $c->renewedFrom->price_paisa];
        $new = (array) $c->terms + ['price' => $c->price_paisa];

        return collect(['price', 'name', 'months', 'visits', 'work', 'not_included', 'pay_parts', 'callouts', 'labour_bp', 'parts_bp'])->filter(fn ($k) => ($old[$k] ?? null) !== ($new[$k] ?? null))->mapWithKeys(fn ($k) => [$k => [$old[$k] ?? null, $new[$k] ?? null]])->all();
    }
}
