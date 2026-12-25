<?php

namespace App\Modules\Family\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Budgets\Support\ExpenseHints;
use App\Modules\Family\Models\FamilyMark;
use App\Modules\Family\Requests\FamilyCostRequest;
use App\Modules\Family\Requests\FamilyGiveRequest;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\FamilyBook;
use App\Modules\Family\Support\FamilyCosts;
use App\Modules\Family\Support\FamilyMonth;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\Family\Support\Members;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M53.02 Costs of a family (/panel/family_costs): a month of common costs and
 * of each member, writing one, money for the common purse, correcting,
 * undoing, marking whose cost an entry was, print and Excel. By hand and not
 * from hisab:crud: an entry is a voucher and has no table with a form of its
 * own. What the reader may see and write is asked of Support\FamilyRights on
 * every page. Added by hand (batch 32).
 */
class FamilyCostController extends Controller
{
    use FamilyPages;

    public function index(Request $request): View
    {
        return view('family::costs.index', FamilyMonth::of(self::business(), $rights = FamilyRights::mine(), self::month($request), self::only($request, $rights)) + ['rights' => $rights, 'userId' => (string) $request->user()->getKey(), 'purse' => FamilyMonth::ownBook(self::business(), $request->user())]);
    }

    public function create(Request $request): View
    {
        return $this->form(null, ['head' => $request->query('head'), 'from' => null]);
    }

    public function store(FamilyCostRequest $request): RedirectResponse
    {
        $rights = $this->writer();
        $values = $request->values(FamilyCosts::readFor($request));

        return $this->trying(function () use ($request, $rights, $values) {
            $voucher = FamilyCosts::cost(self::business(), $rights, $values, (string) $request->user()->getKey());
            \App\Modules\FamilyRemits\Support\RemitUses::fromForm($request, $voucher);
            // What is left of a budget is told only to who sees the budget.
            $hint = $rights->seesAll() ? ExpenseHints::of(self::business())['lines'][$values['head']] ?? null : null;

            return ($request->boolean('again') ? redirect()->route('panel.family_costs.create') : redirect()->route('panel.family_costs.index', ['month' => substr($values['day'], 0, 7)]))
                ->with('success', trim(__('family.done.cost', ['sum' => Money::show((int) $voucher->total_paisa)]).' '.($hint['text'] ?? '').' '.implode(' ', \App\Modules\FamilyYear\Support\YearSheet::after(self::business(), $voucher))));
        });
    }

    public function give(): View
    {
        return $this->giveForm(null);
    }

    public function saveGive(FamilyGiveRequest $request): RedirectResponse
    {
        $rights = $this->writer();

        return $this->trying(function () use ($request, $rights) {
            $voucher = FamilyCosts::give(self::business(), $rights, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.family_costs.index', ['month' => substr($request->validated('day'), 0, 7)])->with('success', __('family.done.give', ['sum' => Money::show((int) $voucher->total_paisa)]));
        });
    }

    public function edit(Voucher $voucher): View|RedirectResponse
    {
        [$mark, $mayChange] = $this->entry($voucher);

        if (! $mayChange) {
            return redirect()->route('panel.family_costs.index')->with('error', __('family.errors.not_yours'));
        }

        $day = \App\Modules\Reports\Support\ReportPeriod::date(substr((string) $voucher->getRawOriginal('voucher_date'), 0, 10));

        if ($voucher->voucher_type === 'family_give') {
            return $this->giveForm($voucher, ['account' => (string) $voucher->lines->first()?->account_id, 'by' => $mark?->paid_by, 'day' => $day]);
        }

        return $this->form($voucher, ['head' => (string) $voucher->lines->firstWhere('line_kind', 'account')?->account_id, 'from' => $voucher->voucher_type === 'family_cost' ? FamilyCosts::POCKET : (string) $voucher->lines->firstWhere('line_kind', 'payment')?->account_id,
            'pocket_of' => $mark?->paid_by, 'for' => $mark?->member_id, 'day' => $day, 'plain' => FamilyCosts::isPlain($voucher)]);
    }

    public function update(Request $request, Voucher $voucher): RedirectResponse
    {
        [$mark, $mayChange] = $this->entry($voucher);

        if (! $mayChange || ! FamilyCosts::isPlain($voucher)) {
            return redirect()->route('panel.family_costs.index')->with('error', __('family.errors.not_yours'));
        }

        $rights = FamilyRights::mine();
        $gives = $voucher->voucher_type === 'family_give';
        $data = $gives ? app(FamilyGiveRequest::class)->values() : app(FamilyCostRequest::class)->values(FamilyCosts::readFor($request, $mark?->member_id));

        return $this->trying(function () use ($request, $rights, $voucher, $data) {
            \App\Modules\FamilyRemits\Support\RemitUses::fromForm($request, FamilyCosts::correct(self::business(), $rights, $voucher, $data, (string) $request->user()->getKey()));

            return redirect()->route('panel.family_costs.index', ['month' => substr($data['day'], 0, 7)])->with('success', __('family.done.corrected'));
        });
    }

    public function undo(Request $request, Voucher $voucher): RedirectResponse
    {
        [, $mayChange] = $this->entry($voucher);

        if (! $mayChange) {
            return redirect()->route('panel.family_costs.index')->with('error', __('family.errors.not_yours'));
        }

        $data = $request->validate(['why' => ['required', ...FieldRules::oneOf(['wrong', 'twice', 'not_paid', 'other'])]], attributes: (array) __('family.fields'));

        return $this->trying(function () use ($request, $voucher, $data) {
            FamilyCosts::undo(self::business(), FamilyRights::mine(), $voucher, (string) __('family.reasons.'.$data['why'], [], 'bn'), (string) $request->user()->getKey());

            return redirect()->route('panel.family_costs.index', ['month' => substr((string) $voucher->getRawOriginal('voucher_date'), 0, 7)])->with('success', __('family.done.undone'));
        });
    }

    /** Entries of a month, to say of many at once whose cost they were. */
    public function marks(Request $request): View
    {
        $rights = $this->manager();
        $month = self::month($request);
        [$from, $until] = FamilyMonth::days($month);
        $all = $request->boolean('all');

        return view('family::costs.marks', ['month' => $month, 'all' => $all, 'members' => Members::options(self::business()), 'names' => FamilyMonth::names(self::business()),
            'rows' => array_values(array_filter(FamilyBook::costs(self::business(), $rights, $from, $until), fn (array $r) => $r['id'] !== null && ($all || ! $r['marked'])))] + FamilyMonth::around($month));
    }

    public function saveMarks(Request $request): RedirectResponse
    {
        $this->manager();
        $data = $request->validate(['vouchers' => ['required', 'array', 'max:500'], 'vouchers.*' => ['uuid'], 'family_for' => ['required', 'string', 'max:40']], attributes: (array) __('family.fields'));
        $for = FamilyCosts::readFor($request);

        return $this->trying(function () use ($request, $data, $for) {
            $n = FamilyCosts::markMany(self::business(), $data['vouchers'], $for, (string) $request->user()->getKey());

            return redirect()->route('panel.family_costs.marks', array_filter(['month' => $request->input('month'), 'all' => $request->input('all')]))->with('success', __('family.done.marked', ['n' => Display::number($n)]));
        });
    }

    public function paper(Request $request): Response
    {
        return $this->file($request, 'pdf');
    }

    public function export(Request $request): Response
    {
        return $this->file($request, 'xlsx');
    }

    private function file(Request $request, string $format): Response
    {
        $rights = FamilyRights::mine();
        abort_if($rights->sees === FamilyRights::NONE, 403);

        return FamilyMonth::file(self::business(), $request->user(), $rights, self::month($request), self::only($request, $rights), $format);
    }

    // ------------------------------------------------------------- inside

    /** @param array<string, mixed> $old */
    private function form(?Voucher $voucher, array $old): View
    {
        $rights = $this->writer();
        $places = FamilyCosts::places(self::business(), $rights);

        return view('family::costs.form', ['voucher' => $voucher, 'rights' => $rights, 'old' => $old + ['pocket_of' => $rights->memberId(), 'for' => null, 'day' => Family::today(), 'plain' => true], 'headings' => FamilyCosts::headings(self::business()), 'places' => $places,
            'members' => $rights->seesAll() ? Members::options(self::business(), $old['pocket_of'] ?? null) : [], 'key' => (string) old('form_key', Str::uuid()), 'today' => Family::today()]);
    }

    /** @param array<string, mixed> $old */
    private function giveForm(?Voucher $voucher, array $old = []): View
    {
        $rights = $this->writer();

        return view('family::costs.give', ['voucher' => $voucher, 'rights' => $rights, 'old' => $old + ['account' => null, 'by' => $rights->memberId(), 'day' => Family::today()], 'places' => FamilyCosts::places(self::business(), $rights),
            'members' => $rights->seesAll() ? Members::options(self::business(), $old['by'] ?? null) : [], 'key' => (string) old('form_key', Str::uuid()), 'today' => Family::today()]);
    }

    /** The mark of an entry the reader may see (else as if it were not there), and whether it may be changed. @return array{0: ?FamilyMark, 1: bool} */
    private function entry(Voucher $voucher): array
    {
        $rights = $this->writer();
        abort_unless(in_array($voucher->voucher_type, Family::TYPES, true), 404);
        $mark = FamilyMark::query()->find($voucher->getKey());
        $sees = $voucher->voucher_type === 'family_give' ? $rights->seesAll() || ($mark?->paid_by !== null && $mark->paid_by === $rights->memberId()) : $rights->mayFor($mark?->member_id);
        abort_unless($sees, 404);

        return [$mark, FamilyCosts::mayChange($voucher->load('lines'), $rights, $mark?->member_id, (string) auth()->id())];
    }

    private function writer(): FamilyRights
    {
        $rights = FamilyRights::mine();
        abort_unless($rights->writes(), 403);

        return $rights;
    }

    private function manager(): FamilyRights
    {
        $rights = FamilyRights::mine();
        abort_unless($rights->manages(), 403);

        return $rights;
    }

    /** YYYY-MM of the address, never after this month. */
    private static function month(Request $request): string
    {
        $said = is_string($request->query('month')) ? $request->query('month') : '';
        $now = substr(Family::today(), 0, 7);

        return preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $said) === 1 && $said <= $now ? $said : $now;
    }

    /** Common, or one member: only what the reader may see; anything else shows all of it. */
    private static function only(Request $request, FamilyRights $rights): ?string
    {
        $said = $request->query('for');

        return match (true) {
            $said === FamilyCosts::COMMON => $rights->seesShared() ? FamilyCosts::COMMON : null,
            is_string($said) && Str::isUuid($said) && $rights->mayFor($said) && Members::query(self::business())->whereKey($said)->exists() => $said,
            default => null,
        };
    }
}
