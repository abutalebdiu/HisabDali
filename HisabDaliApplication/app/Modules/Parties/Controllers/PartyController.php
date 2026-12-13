<?php

namespace App\Modules\Parties\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Requests\PartyRequest;
use App\Modules\Parties\Models\Party;
use App\Support\Access\CurrentBusiness;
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
 */
class PartyController extends Controller
{
    public const FILTERS = ['receive', 'pay', 'archived'];

    public const SORTS = ['name', 'due', 'recent'];

    public function index(Request $request): View
    {
        $role = in_array($request->query('role'), Party::ROLES, true) ? $request->query('role') : null;
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? $request->query('filter') : null;
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'name';
        $search = trim((string) $request->query('q', ''));

        $query = Party::query()->with('roles')->search($search)
            ->where('status', $filter === 'archived' ? Party::ARCHIVED : Party::ACTIVE);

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
        $active = Party::query()->where('status', Party::ACTIVE);

        return view('parties::parties.index', [
            'parties' => $query->paginate(config('hisabdali.lists.per_page'))->withQueryString(),
            'totals' => [
                'receive' => (float) (clone $active)->where('opening_side', 'receive')->sum('opening_amount'),
                'pay' => (float) (clone $active)->where('opening_side', 'pay')->sum('opening_amount'),
                'count' => (clone $active)->count(),
            ],
            'roleCounts' => DB::table('party_roles')->join('parties', 'parties.id', '=', 'party_roles.party_id')
                ->where('parties.business_id', CurrentBusiness::id())->where('parties.status', Party::ACTIVE)
                ->groupBy('role_key')->pluck(DB::raw('count(*)'), 'role_key'),
            'offered' => Party::offeredRoles(CurrentBusiness::get()),
            'role' => $role,
            'filter' => $filter,
            'sort' => $sort,
            'search' => $search,
        ]);
    }

    public function create(Request $request): View
    {
        $party = new Party;
        $want = in_array($request->query('role'), Party::ROLES, true) ? [$request->query('role')] : ['customer'];

        return view('parties::parties.create', [
            'party' => $party,
            'selected' => $want,
            'offered' => Party::offeredRoles(CurrentBusiness::get()),
        ]);
    }

    public function store(PartyRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $party = DB::transaction(function () use ($data) {
            $party = new Party($data);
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
            $party->roles()->createMany(array_map(fn ($r) => ['role_key' => $r], array_values(array_unique($data['roles']))));

            return $party;
        });

        return redirect()->route('panel.parties.show', $party)->with('success', __('parties.created', ['name' => $party->name]));
    }

    public function show(Party $party): View
    {
        return view('parties::parties.show', ['party' => $party->load('roles')]);
    }

    public function edit(Party $party): View
    {
        $party->load('roles');

        return view('parties::parties.edit', [
            'party' => $party,
            'selected' => $party->roleKeys(),
            'offered' => array_values(array_unique([...Party::offeredRoles(CurrentBusiness::get()), ...$party->roleKeys()])),
        ]);
    }

    public function update(PartyRequest $request, Party $party): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($party, $data) {
            $party->fill($data)->save();
            $keep = array_values(array_unique($data['roles']));
            $party->roles()->whereNotIn('role_key', $keep)->delete();
            foreach (array_diff($keep, $party->roleKeys()) as $role) {
                $party->roles()->create(['role_key' => $role]);
            }
        });

        return redirect()->route('panel.parties.show', $party)->with('success', __('parties.updated'));
    }

    /** "বন্ধ করুন": leaves the list and pickers, history stays. Refused while a due is open (FR-M07.01-08). */
    public function archive(Party $party): RedirectResponse
    {
        if (abs($party->balance()) > 0) {
            return back()->with('error', __('parties.archive_due', ['name' => $party->name]));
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

        $party->delete();

        return redirect()->route('panel.parties.index')->with('success', __('parties.deleted', ['name' => $party->name]));
    }
}
