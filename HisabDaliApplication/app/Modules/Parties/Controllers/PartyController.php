<?php

namespace App\Modules\Parties\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Requests\PartyRequest;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyReminderLog;
use App\Modules\Parties\Support\CreditLimit;
use App\Modules\Parties\Support\PartyRoleException;
use App\Modules\Parties\Support\PartyRoles;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * M10.01 Parties and dues (PG-A36 list, PG-A37 form, party detail).
 * Written in the hisab:crud style (crud/parties.php in this module), then hand-edited for
 * roles (M10.04), the earlier balance, filters and totals.
 *
 * BN-09: the ledger (M13) is not built yet, so the balance shown is the
 * earlier balance kept on the party. Merge, erase and export come later.
 *
 * Batch 5 (hand-edited): roles are closed and opened, never deleted
 * (M10.04, PartyRoles); the form also sets the credit limit and days
 * (M10.06) and the SMS choices (M10.05); the detail page shows the due
 * on 1100, its age and the SMS sent.
 */
class PartyController extends Controller
{
    public const FILTERS = ['receive', 'pay', 'archived'];

    public const SORTS = ['name', 'due', 'recent'];

    public function index(Request $request): View
    {
        $role = in_array($request->query('role'), Party::catalogue(), true) ? $request->query('role') : null;
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? $request->query('filter') : null;
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'name';
        $search = trim((string) $request->query('q', ''));

        $role = in_array($role, Party::hiddenRoles(), true) ? null : $role;
        $query = Party::query()->shown()->with('roles')->search($search)
            ->where('status', $filter === 'archived' ? Party::ARCHIVED : Party::ACTIVE);

        // roles() are the open roles only, so a closed role leaves this filter (FR-M10.04-05).
        if ($role) {
            $query->whereHas('roles', fn ($q) => $q->where('role_key', $role));
        }
        if ($filter === 'receive' || $filter === 'pay') {
            $query->where('opening_side', $filter)->where('opening_amount', '>', 0);
        }

        match ($sort) {
            'due' => $query->orderByDesc('opening_amount')->orderBy('name'),
            'recent' => $query->orderByDesc('updated_at'),
            default => $query->orderBy('name'),
        };

        // Totals are for all active parties, not only the page (PG-A36 header).
        $active = Party::query()->shown()->where('status', Party::ACTIVE);

        return view('parties::parties.index', [
            'parties' => $query->paginate(config('hisabdali.lists.per_page'))->withQueryString(),
            'totals' => [
                'receive' => (float) (clone $active)->where('opening_side', 'receive')->sum('opening_amount'),
                'pay' => (float) (clone $active)->where('opening_side', 'pay')->sum('opening_amount'),
                'count' => (clone $active)->count(),
            ],
            'roleCounts' => DB::table('party_roles')->join('parties', 'parties.id', '=', 'party_roles.party_id')
                ->where('parties.business_id', CurrentBusiness::id())->where('parties.status', Party::ACTIVE)
                ->whereNull('party_roles.archived_at')
                ->groupBy('role_key')->pluck(DB::raw('count(*) as n'), 'role_key'),
            'offered' => array_values(array_diff(Party::offeredRoles(CurrentBusiness::get()), Party::hiddenRoles())),
            // BR-M10.05-01: "SMS balance নেই, N জনকে reminder যায়নি".
            'missed' => \App\Support\Access\Access::allows('core.party.reminder.create')
                ? \App\Modules\Parties\Support\DuesReminder::missed(CurrentBusiness::get())->count() : 0,
            'hidden' => Party::hiddenRoles(),
            'role' => $role,
            'filter' => $filter,
            'sort' => $sort,
            'search' => $search,
        ]);
    }

    public function create(Request $request): View
    {
        $party = new Party;
        $want = in_array($request->query('role'), Party::catalogue(), true) ? [$request->query('role')] : ['customer'];

        return view('parties::parties.create', [
            'party' => $party,
            'selected' => $want,
            'offered' => array_values(array_diff(Party::offeredRoles(CurrentBusiness::get()), Party::hiddenRoles())),
        ]);
    }

    public function store(PartyRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $party = DB::transaction(function () use ($data) {
            $party = new Party($data);
            $party->forceFill(self::creditAndSms($data, null));
            $amount = (float) ($data['opening_amount'] ?? 0);
            if ($amount > 0) {
                $party->forceFill([
                    'opening_side' => $data['opening_side'],
                    'opening_amount' => $amount,
                    'opening_date' => $data['opening_date'] ?? now('Asia/Dhaka')->toDateString(),
                    'opening_note' => $data['opening_note'] ?? __('parties.opening_note_default'),
                ]);
            }
            $party->save();
            $party->roles()->createMany(array_map(fn ($r) => ['role_key' => $r], array_values(array_unique(PartyRoles::wanted($data['roles'], null)))));

            return $party;
        });

        return redirect()->route('panel.parties.show', $party)->with('success', __('parties.created', ['name' => $party->name]));
    }

    public function show(Party $party): View
    {
        abort_unless(Party::query()->shown()->whereKey($party->getKey())->exists(), 404);
        $party->load(['roles', 'allRoles']);
        $business = CurrentBusiness::get();

        return view('parties::parties.show', [
            'party' => $party,
            'offered' => array_values(array_diff(Party::offeredRoles($business), Party::hiddenRoles())),
            'hidden' => Party::hiddenRoles(),
            'moduleOff' => array_values(array_diff(PartyRoles::moduleOff($party, $business), Party::hiddenRoles())),
            'credit' => CreditLimit::summary($party),
            'lastSms' => PartyReminderLog::query()->where('party_id', $party->id)->latest()->first(),
        ]);
    }

    public function edit(Party $party): View
    {
        abort_unless(Party::query()->shown()->whereKey($party->getKey())->exists(), 404);
        $party->load(['roles', 'allRoles']);

        return view('parties::parties.edit', [
            'party' => $party,
            'selected' => $party->roleKeys(),
            'offered' => array_values(array_diff(array_unique([...Party::offeredRoles(CurrentBusiness::get()), ...$party->roleKeys()]), Party::hiddenRoles())),
        ]);
    }

    /**
     * Unticking a role closes it (refused while it has a balance or an open
     * use, MSG-M10.04-03, -04); ticking a closed one opens it again.
     */
    public function update(PartyRequest $request, Party $party): RedirectResponse
    {
        $data = $request->validated();
        $before = $party->only(['credit_limit_paisa', 'credit_days', 'sms_statement', 'sms_opt_out']);

        try {
            DB::transaction(function () use ($party, $data) {
                $party->fill($data)->forceFill(self::creditAndSms($data, $party))->save();
                PartyRoles::sync($party, PartyRoles::wanted($data['roles'] ?? [], $party));
            });
        } catch (PartyRoleException $e) {
            return back()->withInput()->withErrors(['roles' => $e->getMessage()]);
        }

        // The credit limit is a money change: audit it (brief: Audit::record for money changes).
        $after = $party->only(array_keys($before));
        $changes = [];
        foreach ($before as $key => $old) {
            if ($old !== $after[$key]) {
                $changes[$key] = ['old' => $old, 'new' => $after[$key]];
            }
        }
        if (array_key_exists('credit_limit_paisa', $changes) || array_key_exists('credit_days', $changes)) {
            Audit::record('core.party.credit_limit.updated', $party,
                summary: __('parties.audit.credit_limit', ['name' => $party->name, 'limit' => $party->credit_limit_paisa === null ? '—' : Money::show((int) $party->credit_limit_paisa)], 'bn'),
                changes: $changes);
        }

        return redirect()->route('panel.parties.show', $party)->with('success', __('parties.updated'));
    }

    /** "এই ভূমিকা বন্ধ" (FR-M10.04-04): MSG-M10.04-01, or why not. */
    public function closeRole(Party $party, string $role): RedirectResponse
    {
        abort_unless(in_array($role, Party::catalogue(), true) && ! in_array($role, Party::hiddenRoles(), true), 404);

        try {
            PartyRoles::close($party, $role);
        } catch (PartyRoleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('parties.role.archived', ['name' => $party->name, 'role' => PartyRoles::label($role)]));
    }

    /** "আবার চালু" (MSG-M10.04-02); also adds a role the party never had. */
    public function openRole(Party $party, string $role): RedirectResponse
    {
        abort_unless(in_array($role, Party::catalogue(), true) && ! in_array($role, Party::hiddenRoles(), true), 404);
        $offered = Party::offeredRoles(CurrentBusiness::get());
        $had = $party->allRoles()->where('role_key', $role)->exists();

        // A role whose module is off can't be given anew (FR-M10.04-02); a closed one can be opened again,
        // but a worker only while a module that has workers is on (the owner, 29 Dec 2026: in a bakery and at a caterer only HR).
        if ((! $had || $role === 'worker') && ! in_array($role, $offered, true)) {
            return back()->with('error', __('parties.role.module_off', ['role' => PartyRoles::label($role)]));
        }

        PartyRoles::open($party, $role);

        return back()->with('success', __('parties.role.restored', ['name' => $party->name, 'role' => PartyRoles::label($role)]));
    }

    /**
     * Credit limit, days and SMS choices from the form (M10.06, M10.05).
     * Fields the person may not set are not in $data (PartyRequest); then
     * a new party gets the defaults and an old one keeps its values.
     */
    private static function creditAndSms(array $data, ?Party $party): array
    {
        $out = [];

        if (array_key_exists('credit_limit', $data)) {
            $out['credit_limit_paisa'] = $data['credit_limit'] === null || $data['credit_limit'] === '' ? null : (int) round(((float) $data['credit_limit']) * 100);
        }
        if (array_key_exists('credit_days', $data)) {
            $out['credit_days'] = $data['credit_days'] === null || $data['credit_days'] === '' ? null : (int) $data['credit_days'];
        }

        $hasMobile = filled($data['mobile'] ?? null);
        if (array_key_exists('sms_statement', $data)) {
            // Only settable when the party has a mobile (§7.1).
            $out['sms_statement'] = $hasMobile && (bool) $data['sms_statement'];
        } elseif ($party === null) {
            $out['sms_statement'] = $hasMobile;
        }
        if (array_key_exists('sms_opt_out', $data)) {
            $out['sms_opt_out'] = (bool) $data['sms_opt_out'];
        }

        return $out;
    }

    /** "বন্ধ করুন": leaves the list and pickers, history stays. Refused while a due is open (FR-M07.01-08). */
    public function archive(Party $party): RedirectResponse
    {
        // Batch 30 (M49.01): nor a member of an association with savings, shares or a loan.
        if (abs($party->balance()) > 0 || ($party->roles()->where('role_key', 'member')->exists() && \App\Modules\CoopMembers\Support\Leaving::open($party) !== [])) {
            return back()->with('error', __('parties.archive_due', ['name' => $party->name]));
        }

        // Batch 33 (M54.01): nor somebody who lives in the mess now.
        if (\App\Modules\MessPeople\Support\Members::lives((string) $party->getKey())) {
            return back()->with('error', __('mess_people.errors.party_here', ['name' => $party->name]));
        }

        $party->forceFill(['status' => Party::ARCHIVED, 'archived_at' => now()])->save();

        return redirect()->route('panel.parties.index')->with('success', __('parties.archived', ['name' => $party->name]));
    }

    /** "আবার চালু": refused if another active party now has the same number (FR-M07.01-03). */
    public function restore(Party $party): RedirectResponse
    {
        if ($party->mobile && Party::query()->where('status', Party::ACTIVE)->where('mobile', $party->mobile)->exists()) {
            return back()->with('error', __('parties.restore_taken'));
        }

        $party->forceFill(['status' => Party::ACTIVE, 'archived_at' => null])->save();

        return redirect()->route('panel.parties.show', $party)->with('success', __('parties.restored'));
    }

    /**
     * Owner only (FR-M10.01-09). Until vouchers exist nothing else refers to a
     * party, so the only block is an earlier balance; otherwise archive it.
     */
    public function destroy(Party $party): RedirectResponse
    {
        if ($party->opening_amount > 0) {
            return back()->with('error', __('parties.in_use'));
        }

        try {
            \Illuminate\Support\Facades\DB::transaction(fn () => $party->delete());
        } catch (\Illuminate\Database\QueryException $e) {
            // 23503: something else still points to this person, such as a time in a mess (batch 33).
            if ($e->getCode() === '23503') {
                return back()->with('error', __('parties.in_use'));
            }

            throw $e;
        }

        return redirect()->route('panel.parties.index')->with('success', __('parties.deleted', ['name' => $party->name]));
    }
}
