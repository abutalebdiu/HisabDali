<?php

namespace App\Modules\MedReturns\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\FeedGoods\Support\Goods;
use App\Modules\MedReturns\Requests\AnswerRequest;
use App\Modules\MedReturns\Requests\GiveBackRequest;
use App\Modules\MedReturns\Requests\TakeBackRequest;
use App\Modules\MedReturns\Support\MedReturnException;
use App\Modules\MedReturns\Support\ReturnList;
use App\Modules\MedReturns\Support\Returns;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Stock\Support\ItemUnits;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * M83.04 "কোম্পানিকে ফেরত ও বদল": what was given back and waits, a new paper,
 * what the company said, and the paper to sign. Written by hand (batch 46):
 * the pages are a process and Support\Returns does the work, so no generator.
 */
class MedReturnController extends Controller
{
    /** Who may see what goods cost, as on the page of expiry. */
    private const COST = 'core.ledger.account.view';

    /** How far ahead lots are offered without a search. */
    private const AHEAD = 90;

    public function index(Request $request): View
    {
        $business = self::business();
        $tab = in_array($request->query('tab'), ReturnList::TABS, true) ? (string) $request->query('tab') : 'waiting';
        $party = self::word($request, 'company');
        $papers = ReturnList::query($business, $tab, $party)->with(['party:id,name', 'voucher:id,status', 'lines'])->paginate(30)->withQueryString();

        return view('med_returns::index', [
            'papers' => $papers, 'figures' => ReturnList::figures($papers->items()), 'tab' => $tab, 'company' => $party, 'companies' => $companies = ReturnList::companies($business), 'today' => Returns::today(),
            'waits' => Access::allows(self::COST) ? array_intersect_key(ReturnList::waits($business), $companies) : null, 'mayWrite' => Access::allows('commerce.pharmacy.return.record'),
        ]);
    }

    public function create(Request $request): View
    {
        $business = self::business();
        $f = ['company' => self::word($request, 'company', 110), 'q' => self::word($request, 'q'), 'lot' => self::word($request, 'lot')];
        $rows = ReturnList::lots($business, $f, self::AHEAD);
        $first = collect($rows)->first(fn (array $r) => (string) $r['lot']->id === $f['lot']);
        // Whose it is: the company that was chosen, else that of the lot he came with, or who brought it.
        $party = Str::isUuid($f['company']) ? $f['company'] : (string) ($first['lot']->good_party_id ?? $first['lot']->party_id ?? '');
        $name = $party !== '' ? '' : (str_starts_with($f['company'], 'n:') ? (Goods::companies($business)[$f['company']] ?? '') : (string) ($first['lot']->good_company ?? ''));

        return view('med_returns::create', [
            'rows' => $rows, 'filters' => $f, 'companies' => Goods::companies($business), 'parties' => Suppliers::options($party ?: null), 'party' => $party, 'name' => $name,
            'ahead' => self::AHEAD, 'today' => Returns::today(), 'formKey' => self::formKey(),
        ]);
    }

    public function store(GiveBackRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $paper = Returns::give(self::business(), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.med_returns.show', $paper)->with('success', __('med_returns.done.given', ['no' => Display::number($paper->number)]));
        });
    }

    public function show(string $medReturn): View
    {
        $paper = Returns::find(self::business(), $medReturn);
        $figure = ReturnList::figures([$paper])[(string) $paper->getKey()];

        return view('med_returns::show', [
            'paper' => $paper, 'figure' => $figure, 'open' => Returns::open($paper), 'today' => Returns::today(), 'mayCost' => Access::allows(self::COST),
            'mayWrite' => Access::allows('commerce.pharmacy.return.record'), 'expiry' => Access::allows('core.inventory.lot.view'),
        ]);
    }

    /** For the company, to print and sign: batch and expiry, never what it had cost. */
    public function paper(string $medReturn): View|RedirectResponse
    {
        $paper = Returns::find(self::business(), $medReturn);

        return $paper->stands() ? view('med_returns::paper', ['paper' => $paper, 'business' => self::business()]) : redirect()->route('panel.med_returns.show', $paper);
    }

    public function answer(string $medReturn): View|RedirectResponse
    {
        $business = self::business();
        $paper = Returns::find($business, $medReturn);
        $open = array_filter(Returns::open($paper), fn (array $o) => $o['qty'] > 0);

        if (! $paper->stands() || $open === []) {
            return redirect()->route('panel.med_returns.show', $paper)->with('error', __('med_returns.errors.'.($paper->stands() ? 'all_answered' : 'undone')));
        }

        return view('med_returns::answer', [
            'paper' => $paper, 'open' => $open, 'units' => ItemUnits::forMany($paper->lines->pluck('item')->unique('id')->values(), $business), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business),
            'owed' => Access::allowsAny(['commerce.pharmacy.company.view', 'core.purchase.purchase.view']) ? Suppliers::owed($business, (string) $paper->party_id) : null, 'mayCost' => Access::allows(self::COST), 'today' => Returns::today(), 'formKey' => self::formKey(),
        ]);
    }

    public function saveAnswer(AnswerRequest $request, string $medReturn): RedirectResponse
    {
        return $this->doing(function () use ($request, $medReturn) {
            $paper = Returns::find(self::business(), $medReturn);
            Returns::answer(self::business(), $paper, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.med_returns.show', $paper)->with('success', __('med_returns.done.answered'));
        });
    }

    public function undoAnswer(TakeBackRequest $request, string $medReturn, string $answer): RedirectResponse
    {
        return $this->doing(function () use ($request, $medReturn, $answer) {
            $paper = Returns::find(self::business(), $medReturn);
            Returns::undoAnswer($paper, $answer, $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.med_returns.show', $paper)->with('success', __('med_returns.done.answer_undone'));
        });
    }

    public function undo(TakeBackRequest $request, string $medReturn): RedirectResponse
    {
        return $this->doing(function () use ($request, $medReturn) {
            $paper = Returns::find(self::business(), $medReturn);
            Returns::undo($paper, $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.med_returns.show', $paper)->with('success', __('med_returns.done.undone'));
        });
    }

    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** Does it, or goes back to the form with the words of what was refused. @param Closure(): RedirectResponse $do */
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (MedReturnException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (ValidationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            return SalesForms::refused($e);
        }
    }

    private static function word(Request $request, string $key, int $max = 60): string
    {
        return is_string($request->query($key)) ? mb_substr(trim($request->query($key)), 0, $max) : '';
    }

    /** Whoever is typed on the refused form keeps the key of the form. */
    private static function formKey(): string
    {
        return is_string(old('form_key')) && Str::isUuid(old('form_key')) ? old('form_key') : (string) Str::uuid();
    }
}
