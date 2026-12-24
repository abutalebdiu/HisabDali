<?php

namespace App\Modules\MosqueCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\Funds\Controllers\SaysNo;
use App\Modules\Funds\Support\Funds;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MosqueCosts\Models\MosqueProject;
use App\Modules\MosqueCosts\Requests\CostRequest;
use App\Modules\MosqueCosts\Support\Costs;
use App\Modules\MosqueCosts\Support\Projects;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M48.04 The costs of a mosque (/panel/mosque_costs): a month, the big buttons and their short form, taking back. Added by hand (batch 30). */
class MosqueCostController extends Controller
{
    use SaysNo;

    public function index(Request $request): View
    {
        $business = self::business();
        $asked = BanglaInput::digits((string) $request->query('month', ''));
        $now = substr(CommunitySettings::today(), 0, 7);
        $month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $asked) && $asked <= $now ? $asked : $now;
        $first = CarbonImmutable::parse($month.'-01');

        return view('mosque_costs::index', [
            'month' => $first, 'isNow' => $month === $now, 'sums' => Costs::month($business, $month), 'names' => Funds::names($business), 'funded' => Funds::active($business)->isNotEmpty(),
            'costs' => Costs::list($business, $first->toDateString(), $first->endOfMonth()->toDateString())->paginate(50)->withQueryString(), 'bills' => self::bills(),
            'may' => Access::allows('community.mosque.cost.record'), 'manage' => Access::allows('community.mosque.cost.manage'), 'canOpen' => Access::allows('core.ledger.expense.view'),
        ]);
    }

    public function create(Request $request): View
    {
        $business = self::business();
        $kind = old('kind', $request->query('kind'));
        $kind = is_string($kind) && array_key_exists($kind, Costs::KINDS) ? $kind : 'other';
        // Headings a mosque needs, offered in the ordinary expense form too from now on.
        array_map(fn (string $code) => SystemAccounts::ensure($business, $code), ['5978', '5979', '5984']);
        $asked = $request->query('project');
        $project = is_string($asked) && Projects::takes($business, $asked) ? MosqueProject::query()->find($asked) : null;
        $accounts = MoneyAccounts::options();

        return view('mosque_costs::form', [
            'kind' => $kind, 'project' => $project, 'projects' => Projects::options($business, $project?->getKey() ?? old('project_id')), 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'headings' => $kind === 'other' ? Costs::headings() : [],
            'suppliers' => $kind === 'help' ? [] : Costs::suppliers($business), 'today' => CommunitySettings::today(), 'key' => (string) old('form_key', Str::uuid()),
            // Help for the poor usually comes out of zakat, building out of the fund of the project.
            'fund' => $project?->fund_id ?? ($kind === 'help' ? Funds::active($business)->firstWhere('kind', 'zakat')?->getKey() : null),
        ]);
    }

    public function store(CostRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $data = $request->details();
            $voucher = Costs::record(self::business(), $data, (string) $request->user()->getKey());
            $to = filled($data['project_id'] ?? null) ? route('panel.mosque_costs.projects.show', $data['project_id']) : route('panel.mosque_costs.index', ['month' => $voucher->voucher_date->format('Y-m')]);

            return redirect()->to($to)->with('success', __('mosque_costs.done.written', ['sum' => Money::show((int) $voucher->total_paisa), 'number' => $voucher->number]));
        }, ['voucher_date' => 'day'], 'account_id');
    }

    public function undo(Request $request, Voucher $voucher): RedirectResponse
    {
        $request->merge(['why' => BanglaInput::text($request->input('why'))]);

        return $this->trying(function () use ($request, $voucher) {
            Costs::undo($voucher, (string) $request->input('why'), (string) $request->user()->getKey());

            return back()->with('success', __('mosque_costs.done.undone', ['number' => $voucher->number]));
        }, ['reason' => 'why'], 'why');
    }

    /** Regular bills (M13.13) that are due or soon will be; nothing for who may not see them. @return Collection<int, RecurringBillRun> */
    private static function bills(): Collection
    {
        return Access::allows('core.ledger.bill.view') ? RecurringBillRun::query()->open()->where('remind_on', '<=', CommunitySettings::today())->orderBy('last_date')->orderBy('name')->limit(20)->get() : collect();
    }
}
