<?php

namespace App\Modules\FamilyRemits\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Family\Controllers\FamilyPages;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\FamilyCosts;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\FamilyRemits\Models\FamilyRemit;
use App\Modules\FamilyRemits\Requests\FamilyRemitRequest;
use App\Modules\FamilyRemits\Support\RemitBook;
use App\Modules\FamilyRemits\Support\Remits;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M53.04 Money sent from abroad: the list, writing one, the page of one,
 * putting right and taking back. By hand and not from hisab:crud: an entry is
 * a voucher with a row beside it. Added by hand (batch 33).
 */
class FamilyRemitController extends Controller
{
    use FamilyPages;

    public function index(): View
    {
        self::rights();
        $all = array_reverse(RemitBook::all(self::business()));
        $rows = Remits::query(self::business())->get()->keyBy(fn (FamilyRemit $r) => (string) $r->getKey());

        return view('family_remits::index', ['all' => array_slice($all, 0, 100), 'count' => count($all), 'remits' => $rows, 'left' => array_sum(array_column($all, 'left')), 'unnamed' => Remits::unnamed(self::business()),
            'records' => Access::allows('home.family.remit.record'), 'manages' => Access::allows('home.family.remit.manage'), 'tick' => Family::setting(self::business(), 'remit_tick', false)]);
    }

    public function create(): View
    {
        return $this->form(null, ['day' => Family::today()]);
    }

    public function store(FamilyRemitRequest $request): RedirectResponse
    {
        $rights = self::rights();

        return $this->trying(function () use ($request, $rights) {
            $remit = Remits::record(self::business(), $rights, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.family_remits.show', $remit)->with('success', __('family_remits.done.recorded'));
        });
    }

    /** An entry of the own book on "money from abroad" gets its page here. */
    public function adopt(Request $request): RedirectResponse
    {
        self::rights();
        $remit = Remits::adopt(self::business(), (string) $request->validate(['voucher' => ['required', 'uuid']])['voucher'], (string) $request->user()->getKey());

        return redirect()->route(Access::allows('home.family.remit.manage') ? 'panel.family_remits.edit' : 'panel.family_remits.show', $remit);
    }

    public function show(Request $request, FamilyRemit $familyRemit): View
    {
        self::rights();
        $familyRemit->load(['voucher', 'member', 'party']);
        $made = RemitBook::one(self::business(), $familyRemit);

        return view('family_remits::show', ['remit' => $familyRemit, 'made' => $made, 'stands' => $familyRemit->voucher->status === Voucher::POSTED, 'sums' => $request->boolean('sums'), 'letter' => RemitBook::letter($familyRemit, $made, $request->boolean('sums')),
            'records' => Access::allows('home.family.remit.record'), 'manages' => Access::allows('home.family.remit.manage')]);
    }

    public function edit(FamilyRemit $familyRemit): View|RedirectResponse
    {
        self::rights();
        $voucher = $familyRemit->voucher;

        if ($voucher->status !== Voucher::POSTED) {
            return redirect()->route('panel.family_remits.show', $familyRemit)->with('error', __('family_remits.errors.gone'));
        }

        $more = (int) ($familyRemit->said('incentive_paisa') ?? 0);
        $taka = fn (int $paisa) => $paisa === 0 ? '' : preg_replace('/\.00$/', '', Money::toTaka($paisa));

        return $this->form($familyRemit, ['day' => $voucher->voucher_date->format('Y-m-d'), 'sender' => $familyRemit->senderKey(), 'plain' => $plain = Remits::isPlain($voucher), 'sum' => $taka(($plain ? (int) $voucher->total_paisa : (RemitBook::cameOf([(string) $voucher->getKey()])[(string) $voucher->getKey()] ?? 0)) - $more), 'incentive' => $taka($more),
            'account' => (string) $voucher->lines->firstWhere('line_kind', VoucherLine::PAYMENT)?->account_id, 'words' => $voucher->notes, 'purposes' => array_map(fn (array $p) => ['name' => $p['name'], 'sum' => $taka((int) $p['paisa'])], $familyRemit->purposes())] + $familyRemit->content());
    }

    public function update(FamilyRemitRequest $request, FamilyRemit $familyRemit): RedirectResponse
    {
        $rights = self::rights();

        return $this->trying(function () use ($request, $rights, $familyRemit) {
            Remits::change(self::business(), $rights, $familyRemit, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.family_remits.show', $familyRemit)->with('success', __('family_remits.done.changed'));
        });
    }

    public function undo(Request $request, FamilyRemit $familyRemit): RedirectResponse
    {
        self::rights();
        $data = $request->validate(['why' => ['required', ...FieldRules::oneOf(['wrong', 'twice', 'other'])]], attributes: (array) __('family.fields'));

        return $this->trying(function () use ($request, $familyRemit, $data) {
            Remits::undo(self::business(), $familyRemit, (string) __('family_remits.reasons.'.$data['why'], [], 'bn'), (string) $request->user()->getKey());

            return redirect()->route('panel.family_remits.index')->with('success', __('family_remits.done.undone'));
        });
    }

    /** "The tick is on by itself" in the forms of costs. */
    public function setting(Request $request): RedirectResponse
    {
        self::rights();
        Family::saveSetting(self::business(), 'remit_tick', $request->boolean('remit_tick'));

        return redirect()->route('panel.family_remits.index')->with('success', __('family_remits.done.setting'));
    }

    // ------------------------------------------------------------- inside

    /** @param array<string, mixed> $old */
    private function form(?FamilyRemit $remit, array $old): View
    {
        $rights = self::rights();
        $places = FamilyCosts::places(self::business(), $rights);
        $max = (int) config('hisabdali.family.remit_purposes_max', 8);
        $text = fn (mixed $v) => is_scalar($v) ? (string) $v : '';
        $purposes = array_values(array_map(fn (mixed $p) => ['name' => $text(((array) $p)['name'] ?? ''), 'sum' => $text(((array) $p)['sum'] ?? '')], (array) old('purposes', $old['purposes'] ?? [])));
        $purposes = array_slice([...$purposes, ...array_fill(0, max(0, 4 - count($purposes)), ['name' => '', 'sum' => ''])], 0, $max);

        return view('family_remits::form', ['remit' => $remit, 'old' => $old + ['sender' => '', 'plain' => true, 'account' => array_key_first($places)], 'purposes' => $purposes, 'places' => $places, 'senders' => Remits::senders(self::business(), $remit),
            'today' => Family::today(), 'key' => (string) old('form_key', Str::uuid()), 'hint' => (array) config('hisabdali.family.remit_incentive_hint')]);
    }

    /** These pages tell of income and of what is left, so they are for who sees all of the family, whatever keys a role was given. */
    private static function rights(): FamilyRights
    {
        $rights = FamilyRights::mine();
        abort_unless($rights->seesAll(), 403);

        return $rights;
    }
}
