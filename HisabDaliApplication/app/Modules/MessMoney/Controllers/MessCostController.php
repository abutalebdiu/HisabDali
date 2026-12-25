<?php

namespace App\Modules\MessMoney\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\MessMoney\Models\MessCost;
use App\Modules\MessMoney\Requests\MessCostRequest;
use App\Modules\MessMoney\Support\MessCash;
use App\Modules\MessMoney\Support\MessCosts;
use App\Modules\MessMoney\Support\MonthPaper;
use App\Modules\MessMoney\Support\Months;
use App\Modules\MessMoney\Support\Ways;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M54.03 Bazar and other costs of a mess (/panel/mess_costs): the month by
 * heading and by who shopped, writing, putting right and taking back. By hand
 * and not from hisab:crud: an entry is a voucher and has no table of its own.
 * Added by hand (batch 33).
 */
class MessCostController extends Controller
{
    use MessMoneyPages;

    public function index(Request $request): View
    {
        $month = self::month($request);
        $rows = self::rows($month);
        $heads = $who = [];

        foreach ($rows as $r) {
            $heads[$r['heads']] = ($heads[$r['heads']] ?? 0) + $r['paisa'];
            // Who shopped is about the bazar alone; a bill somebody took to the bank is not his shopping.
            if ($r['code'] === Ways::BAZAR) {
                $who[(string) $r['who_id']] = ['name' => (string) $r['who'], 'paisa' => ($who[(string) $r['who_id']]['paisa'] ?? 0) + $r['paisa']];
            }
        }

        arsort($heads);
        uasort($who, fn (array $a, array $b) => $b['paisa'] <=> $a['paisa']);
        $only = array_filter(['head' => $request->query('head'), 'who' => $request->query('who')], fn ($v) => is_string($v) && $v !== '');
        $me = (string) $request->user()->getKey();
        $closed = Months::isClosed(self::business(), $month);

        return view('mess_money::costs.index', self::around($month) + ['total' => array_sum(array_column($rows, 'paisa')), 'heads' => $heads, 'who' => $who, 'only' => $only, 'closed' => $closed,
            'rows' => array_map(fn (array $r) => $r + ['may' => ! $closed && $r['id'] !== null && $r['posted'] && in_array($r['type'], MessCosts::TYPES, true)
                && (Access::allows('home.mess.cost.manage') || ($r['created_by'] === $me && Access::allows('home.mess.cost.record') && Carbon::parse($r['created_at'], 'UTC')->timezone('Asia/Dhaka')->toDateString() === Mess::today()))],
                array_values(array_filter($rows, fn (array $r) => (! isset($only['head']) || $r['heads'] === $only['head']) && (! isset($only['who']) || ($r['who_id'] === $only['who'] && $r['code'] === Ways::BAZAR))))),
            'bills' => Access::allows('core.ledger.bill.view') ? Months::openBills(self::business(), ...Mess::days($month)) : collect()]);
    }

    public function create(Request $request): View
    {
        return $this->form(null, $request->query('kind') === 'other', []);
    }

    public function store(MessCostRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $voucher = MessCosts::write(self::business(), $request->values(), (string) $request->user()->getKey(), $request->photo());
            $to = $request->boolean('again') ? ['panel.mess_costs.create', array_filter(['kind' => $request->input('kind')])] : ['panel.mess_costs.index', ['month' => substr(self::dayOf($voucher), 0, 7)]];

            return self::done($to[0], $to[1], 'cost', ['sum' => Money::show((int) $voucher->total_paisa)]);
        });
    }

    public function edit(Request $request, string $cost): View|RedirectResponse
    {
        $voucher = self::voucher($cost, MessCosts::TYPES);

        if (! MessCash::mayChange($voucher, (string) $request->user()->getKey())) {
            return redirect()->route('panel.mess_costs.index')->with('error', __('mess_money.errors.not_yours'));
        }

        $head = $voucher->lines->firstWhere('line_kind', 'account');

        return $this->form($voucher, $head?->account?->code !== Ways::BAZAR, ['head' => (string) $head?->account_id, 'day' => self::dayOf($voucher), 'who' => MessCost::query()->find($voucher->getKey())?->member_id,
            'from' => $voucher->voucher_type === 'mess_own_cost' ? MessCosts::POCKET : (string) $voucher->lines->firstWhere('line_kind', 'payment')?->account_id]);
    }

    public function update(MessCostRequest $request, string $cost): RedirectResponse
    {
        return $this->trying(function () use ($request, $cost) {
            $new = MessCosts::correct(self::business(), self::voucher($cost, MessCosts::TYPES), $request->values(), (string) $request->user()->getKey(), $request->photo());

            return self::done('panel.mess_costs.index', ['month' => substr(self::dayOf($new), 0, 7)], 'corrected');
        });
    }

    public function undo(Request $request, string $cost): RedirectResponse
    {
        $data = $request->validate(['why' => ['required', ...FieldRules::oneOf(MessCash::WHY)]], attributes: (array) __('mess_money.fields'));

        return $this->trying(function () use ($request, $cost, $data) {
            $voucher = self::voucher($cost, MessCosts::TYPES);
            MessCosts::undo(self::business(), $voucher, $data['why'], (string) $request->user()->getKey());

            return self::done('panel.mess_costs.index', ['month' => substr(self::dayOf($voucher), 0, 7)], 'undone');
        });
    }

    public function photo(string $cost): Response
    {
        return Receipts::show(self::voucher($cost, MessCosts::TYPES));
    }

    public function paper(Request $request): Response
    {
        return MonthPaper::costs(self::business(), $request->user(), $month = self::month($request), self::rows($month), 'pdf');
    }

    public function export(Request $request): Response
    {
        return MonthPaper::costs(self::business(), $request->user(), $month = self::month($request), self::rows($month), 'xlsx');
    }

    /** @return list<array<string, mixed>> */
    private static function rows(string $month): array
    {
        return MessCosts::rows(self::business(), ...Mess::days($month));
    }

    /** @param array<string, mixed> $old */
    private function form(?Voucher $voucher, bool $other, array $old): View
    {
        $business = self::business();
        $day = is_string($said = old('day', $old['day'] ?? null)) && preg_match('/^\d{4}-\d\d-\d\d$/', $said) && checkdate((int) substr($said, 5, 2), (int) substr($said, 8, 2), (int) substr($said, 0, 4)) ? $said : Mess::today();
        $turn = $voucher === null && ! $other ? MessCosts::shopperOn($business, $day) : null;
        $headings = MessCosts::headings($business);

        return view('mess_money::costs.form', ['voucher' => $voucher, 'other' => $other, 'plain' => $voucher === null || MessCosts::isPlain($voucher), 'photo' => $voucher !== null && Receipts::has($voucher), 'turn' => $turn, 'today' => Mess::today(), 'key' => (string) old('form_key', Str::uuid()),
            'headings' => $headings, 'bazar' => array_key_first(array_filter($headings, fn (array $h) => $h['code'] === Ways::BAZAR)), 'places' => MessCash::places($business),
            'members' => Mess::here($business, $voucher === null ? \Carbon\CarbonImmutable::parse(Mess::today())->subDays(31)->toDateString() : $day, Mess::today())->mapWithKeys(fn (MessMember $m) => [(string) $m->getKey() => $m->name()])->all(),
            'old' => $old + ['head' => null, 'day' => $day, 'who' => $turn?->getKey(), 'from' => null]]);
    }
}
