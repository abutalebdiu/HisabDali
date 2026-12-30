<?php

namespace App\Modules\FishPonds\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Farm\Support\LeaseTerms;
use App\Modules\FishPonds\Models\FishLease;
use App\Modules\FishPonds\Models\FishLeasePond;
use App\Modules\FishPonds\Requests\FishLeaseRequest;
use App\Modules\FishPonds\Requests\LeasePayRequest;
use App\Modules\FishPonds\Support\Leases;
use App\Modules\FishPonds\Support\Ponds;
use App\Modules\FishPonds\Support\PondSettings;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Requests\ReasonRequest;
use App\Modules\Purchases\Support\Suppliers;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M85.01 Leases of ponds: from whom, until when, what is still to be paid, paying, renewing, giving back. Written by hand (batch 47): its pages are steps, not a plain list with a form. */
class FishLeaseController extends Controller
{
    use FishPages;

    public function index(): View
    {
        $all = Leases::all($this->business());
        $dues = $all->mapWithKeys(fn (FishLease $l) => [(string) $l->getKey() => collect(Leases::dues($l))]);
        $leased = FishLeasePond::query()->whereNotNull('running_pond_id')->pluck('running_pond_id')->flip();
        // Ponds marked as leased on the pages of animals, whose lease was never written.
        $without = Ponds::all($this->business())->filter(fn (LivestockUnit $u) => $u->asset->ownership === 'lease' && ! isset($leased[(string) $u->getKey()]))->values();

        return view('fish_ponds::fish_leases.index', ['running' => $all->filter(fn (FishLease $l) => $l->isRunning())->values(), 'ended' => $all->reject(fn (FishLease $l) => $l->isRunning() || $l->state === FishLease::CANCELLED)->values(), 'dues' => $dues, 'without' => $without]);
    }

    public function create(Request $request): View
    {
        $ids = array_filter((array) $request->query('ponds', []), is_string(...));
        $busy = FishLeasePond::query()->whereNotNull('running_pond_id')->pluck('running_pond_id')->map(strval(...))->flip();

        return view('fish_ponds::fish_leases.create', ['lease' => null, 'renew' => false, 'ponds' => Ponds::all($this->business())->reject(fn (LivestockUnit $u) => isset($busy[(string) $u->getKey()]))->values(), 'chosen' => $ids, 'parties' => $this->parties(), 'mayParty' => Access::allows(FishLeaseRequest::PARTY_KEY), 'today' => PondSettings::today(), 'formKey' => (string) Str::uuid(), 'remind' => (int) PondSettings::get('remind_days')]);
    }

    public function store(FishLeaseRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $lease = Leases::create($this->business(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_leases.show', $lease)->with('success', __('fish_leases.done.new'));
        });
    }

    public function show(string $lease): View
    {
        $lease = Leases::find($this->business(), $lease);
        $dues = Leases::dues($lease);
        $pays = MoneyAccounts::options();
        $owed = Suppliers::owed($this->business(), (string) $lease->party_id);

        return view('fish_ponds::fish_leases.show', [
            'lease' => $lease, 'state' => Leases::state($lease), 'dues' => $dues, 'years' => Leases::years($lease), 'vouchers' => Leases::vouchers($lease), 'open' => collect($dues)->filter(fn (array $d) => $d['left'] > 0)->values(),
            'next' => FishLease::query()->where('renewed_from_id', $lease->getKey())->first(), 'mayManage' => Access::allows('agri.fishery.lease.manage'), 'payments' => $pays, 'payment' => Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays),
            'owed' => $owed, 'payUrl' => $owed > 0 && Access::allows('core.purchase.supplier_payment.create') ? route('panel.supplier_payments.create', ['party' => $lease->party_id]) : null, 'today' => PondSettings::today(), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function edit(string $lease): View|RedirectResponse
    {
        $lease = Leases::find($this->business(), $lease);

        if (! $lease->isRunning()) {
            return redirect()->route('panel.fish_leases.show', $lease)->with('error', __('fish_ponds.errors.lease_over'));
        }

        return view('fish_ponds::fish_leases.edit', ['lease' => $lease, 'free' => Leases::vouchers($lease)->isEmpty(), 'remind' => $lease->remind_days]);
    }

    public function update(FishLeaseRequest $request, string $lease): RedirectResponse
    {
        return $this->doing(function () use ($request, $lease) {
            $lease = Leases::find($this->business(), $lease);

            // Money was written while the form was open: only the note and the reminder of it count.
            if (! $request->boolean('only_note') && Leases::vouchers($lease)->isNotEmpty()) {
                return back()->withInput()->with('error', __('fish_ponds.errors.has_money'));
            }

            Leases::update($lease, $request->details());

            return redirect()->route('panel.fish_leases.show', $lease)->with('success', __('fish_leases.done.updated'));
        });
    }

    public function renewal(string $lease): View|RedirectResponse
    {
        $lease = Leases::find($this->business(), $lease);

        if (! $lease->isRunning()) {
            return redirect()->route('panel.fish_leases.show', $lease)->with('error', __('fish_ponds.errors.lease_over'));
        }

        return view('fish_ponds::fish_leases.create', ['lease' => $lease, 'renew' => true, 'today' => ($lease->to_on?->copy()->addDay() ?? now('Asia/Dhaka'))->toDateString(), 'formKey' => (string) Str::uuid(), 'remind' => $lease->remind_days]);
    }

    public function renew(FishLeaseRequest $request, string $lease): RedirectResponse
    {
        return $this->doing(function () use ($request, $lease) {
            $new = Leases::renew(Leases::find($this->business(), $lease), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_leases.show', $new)->with('success', __('fish_leases.done.renewed'));
        });
    }

    public function pay(LeasePayRequest $request, string $lease): RedirectResponse
    {
        return $this->doing(function () use ($request, $lease) {
            $voucher = Leases::pay(Leases::find($this->business(), $lease), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_leases.show', $lease)->with('success', __('fish_leases.done.paid', ['sum' => \App\Modules\Ledger\Support\Money::show((int) $voucher->total_paisa)]));
        });
    }

    public function takeBack(ReasonRequest $request, string $lease, string $voucher): RedirectResponse
    {
        return $this->doing(function () use ($request, $lease, $voucher) {
            Leases::takeBack(Leases::find($this->business(), $lease), $voucher, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_leases.show', $lease)->with('success', __('fish_leases.done.taken_back'));
        });
    }

    public function giveBack(Request $request, string $lease): RedirectResponse
    {
        is_string($request->input('on')) && $request->merge(['on' => trim((string) BanglaInput::digits($request->input('on')))]);
        $v = $request->validate(['on' => ['required', ...FieldRules::businessDate()], 'close' => ['nullable', 'boolean']], attributes: (array) __('fish_leases.fields'));

        return $this->doing(function () use ($request, $lease, $v) {
            Leases::giveBack(Leases::find($this->business(), $lease), (string) $v['on'], (bool) ($v['close'] ?? false), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_leases.show', $lease)->with('success', __('fish_leases.done.returned'));
        }, ['reason' => 'on']);
    }

    public function cancel(ReasonRequest $request, string $lease): RedirectResponse
    {
        return $this->doing(function () use ($request, $lease) {
            Leases::cancel(Leases::find($this->business(), $lease), (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_leases.index')->with('success', __('fish_leases.done.cancelled'));
        });
    }

    /** The words of a frequency, for the pages. */
    public static function every(FishLease $lease): string
    {
        return (string) __('plots.lease.freqs.'.(in_array($lease->freq, LeaseTerms::FREQS, true) ? $lease->freq : 'yearly'));
    }
}
