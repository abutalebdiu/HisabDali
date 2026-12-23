<?php

namespace App\Modules\TravelPackages\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Operation;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\TravelBookings\Support\BookingException;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Models\TravelPackage;
use App\Modules\TravelPackages\Requests\TravelGroupRequest;
use App\Modules\TravelPackages\Support\GroupList;
use App\Modules\TravelPackages\Support\Groups;
use App\Modules\TravelPackages\Support\Packages;
use App\Modules\TravelPackages\Support\TravelException;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M44.01 Groups of a package: days, seats, prices, steps, a copy for another day, the paper to give out and the list of who travels. Added by hand (batch 27). */
class TravelGroupController extends Controller
{
    public function create(TravelPackage $travelPackage): View|RedirectResponse
    {
        if (! $travelPackage->active) {
            return redirect()->route('panel.travel_packages.show', $travelPackage)->with('error', __('travel_packages.errors.package_off'));
        }

        return $this->form($travelPackage, (new TravelGroup)->forceFill(['name' => null, 'booking_open' => true]));
    }

    public function store(TravelGroupRequest $request, TravelPackage $travelPackage): RedirectResponse
    {
        return $this->trying(function () use ($request, $travelPackage) {
            $group = Groups::create($travelPackage, $request->details(), (string) $request->user()->getKey());

            return $this->to($group, 'group_created', ['name' => $group->name]);
        });
    }

    public function show(TravelGroup $travelGroup): View
    {
        $travelGroup->load(['package', 'operation', 'prices']);
        $flow = StatusFlow::for('operation', Operation::TRAVEL_GROUP);

        return view('travel_packages::groups.show', [
            'group' => $travelGroup, 'count' => Groups::counts([$travelGroup])[(string) $travelGroup->getKey()], 'standing' => Groups::standing($travelGroup),
            'steps' => array_values(array_filter($flow->allowedFrom($travelGroup->state), fn (string $to) => $to !== TravelGroup::CANCELLED)), 'mayCancel' => $flow->allows($travelGroup->state, TravelGroup::CANCELLED),
            'warnings' => TravelSettings::warnings(CurrentBusiness::get(), TravelSettings::neededFor($travelGroup->package->kind)), 'today' => TravelSettings::today(), 'copyKey' => (string) Str::uuid(),
        ]);
    }

    public function edit(TravelGroup $travelGroup): View|RedirectResponse
    {
        if ($travelGroup->isOver()) {
            return redirect()->route('panel.travel_packages.groups.show', $travelGroup)->with('error', __('travel_packages.errors.over', ['state' => $travelGroup->stateLabel()]));
        }

        return $this->form($travelGroup->package, $travelGroup->load('prices'));
    }

    public function update(TravelGroupRequest $request, TravelGroup $travelGroup): RedirectResponse
    {
        return $this->trying(function () use ($request, $travelGroup) {
            $group = Groups::update($travelGroup, $request->details(), (string) $request->user()->getKey());

            return $this->to($group, 'group_updated', ['name' => $group->name]);
        });
    }

    public function copy(Request $request, TravelGroup $travelGroup): RedirectResponse
    {
        $data = $request->validate([
            'copy_day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.TravelSettings::today(), 'before_or_equal:2100-12-31'],
            'copy_name' => ['required', 'string', 'min:2', 'max:120'], 'form_key' => ['nullable', 'uuid'],
        ], attributes: ['copy_day' => __('travel_packages.copy.day'), 'copy_name' => __('travel_packages.group_fields.name')]);

        return $this->trying(function () use ($request, $travelGroup, $data) {
            $group = Groups::copy($travelGroup, $data['copy_day'], (string) BanglaInput::text($data['copy_name']), (string) $request->user()->getKey(), $data['form_key'] ?? null);

            return $this->to($group, 'group_created', ['name' => $group->name]);
        }, 'copy_day');
    }

    public function move(Request $request, TravelGroup $travelGroup): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'string', 'in:'.implode(',', TravelGroup::STATES)], 'reason' => ['nullable', 'string', 'max:250']], attributes: ['reason' => __('travel_packages.move.reason')]);

        // Setting a group back takes the income of its bookings back: that is for whoever may undo money.
        abort_if($travelGroup->state === TravelGroup::TRAVELLING && $data['to'] === TravelGroup::ACTIVE && ! Access::allows('service.travel.money.manage'), 403);

        return $this->trying(function () use ($request, $travelGroup, $data) {
            $group = Groups::move($travelGroup, $data['to'], (string) $request->user()->getKey(), isset($data['reason']) ? trim($data['reason']) : null);

            return $this->to($group, 'moved', ['name' => $group->name, 'state' => $group->stateLabel()]);
        });
    }

    /** What is given out: a text to copy here, and the same on paper with ?print=1. */
    public function paper(Request $request, TravelGroup $travelGroup): View
    {
        $business = CurrentBusiness::get();
        $travelGroup->load(['package', 'operation', 'prices']);

        if (! $request->boolean('print')) {
            return view('travel_packages::groups.paper', ['group' => $travelGroup, 'text' => Packages::shareText($business, $travelGroup), 'warnings' => TravelSettings::warnings($business, TravelSettings::neededFor($travelGroup->package->kind))]);
        }

        $layout = PrintLayout::for($business, 'invoice', paper: 'a4');

        return view('travel_packages::groups.print', [
            'layout' => ['show_signature' => false] + $layout, 'group' => $travelGroup, 'title' => $travelGroup->package->kindLabel($layout['language']), 'docNumber' => PrintLayout::num($layout, $travelGroup->number()), 'docDate' => PrintLayout::num($layout, now('Asia/Dhaka')->format('d-m-Y')),
            // M44.06 (batch 28): in the language of the paper.
            'gather' => \App\Modules\TravelReminders\Support\Gather::text($travelGroup, locale: $layout['language']),
            'licences' => array_values(array_filter(array_map(fn (string $k) => TravelSettings::licenceText($business, $k, $layout['language']), TravelSettings::neededFor($travelGroup->package->kind)))),
        ]);
    }

    /** Who travels; ?whole=1 shows whole passport numbers, ?print=1 is the paper, ?export=xlsx the file. */
    public function people(Request $request, TravelGroup $travelGroup): View|Response
    {
        $whole = $request->boolean('whole');
        abort_if($whole && ! Access::allows('service.travel.traveller.reveal'), 403);
        $travelGroup->load(['package', 'operation']);
        $mayExport = Access::allows('core.report.report.export');

        if ($request->query('export') === 'xlsx') {
            abort_unless($mayExport, 403);
            GroupList::seen($travelGroup, 'exported', $whole, count(GroupList::rows($travelGroup)));

            return GroupList::excel($travelGroup, CurrentBusiness::get(), $request->user(), $whole);
        }

        $rows = GroupList::rows($travelGroup, $whole);
        $whole && GroupList::seen($travelGroup, 'seen', true, count($rows));

        return view($request->boolean('print') ? 'travel_packages::groups.people_print' : 'travel_packages::groups.people', ['group' => $travelGroup, 'rows' => $rows, 'whole' => $whole, 'mayExport' => $mayExport, 'business' => CurrentBusiness::get()]);
    }

    private function form(TravelPackage $package, TravelGroup $group): View
    {
        $rows = $group->exists ? $group->prices->where('active', true)->map(fn ($p) => ['id' => (string) $p->getKey(), 'name' => $p->name, 'for_whom' => $p->for_whom, 'no_seat' => ! $p->takes_seat, 'price' => \App\Modules\Ledger\Support\Money::toTaka($p->price_paisa)])->values()->all() : [];
        $rows = array_values((array) old('prices', $rows));
        // A few empty rows to write in; with javascript off that is all there is.
        $least = $rows === [] ? ['adult', 'child', 'infant'] : ['adult', 'adult'];
        $most = (int) TravelSettings::get('max_prices');

        foreach ($least as $for) {
            count($rows) < $most && $rows[] = ['id' => null, 'name' => null, 'for_whom' => $for, 'no_seat' => $for === 'infant', 'price' => null];
        }

        return view('travel_packages::groups.form', ['package' => $package, 'group' => $group, 'rows' => $rows, 'formKey' => old('form_key', (string) Str::uuid())]);
    }

    private function trying(Closure $do, ?string $field = null): RedirectResponse
    {
        try {
            return $do();
        } catch (TravelException $e) {
            return $e->field === 'travel' ? back()->withInput()->with('error', $e->userMessage()) : back()->withInput()->withErrors([$field ?? $e->field => $e->userMessage()]);
        } catch (BookingException|VoucherException|OperationException $e) {
            // The bookings of the group, their income or its number said no: nothing was changed.
            return back()->withInput()->with('error', match (true) {
                $e instanceof BookingException => $e->userMessage(),
                $e instanceof OperationException => $e->text(),
                default => $e->getMessage(),
            });
        } catch (\App\Modules\TravelBookings\Support\BookingException $e) {
            // M44.03: a group that is set back takes its income back, unless money came in against it since.
            return back()->withInput()->with('error', $e->userMessage());
        } catch (\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException $e) {
            return back()->withInput()->with('error', (string) \App\Modules\Vouchers\Support\Vouchers::message($e));
        }
    }

    /** @param array<string, string> $values */
    private function to(TravelGroup $group, string $message, array $values): RedirectResponse
    {
        return redirect()->route('panel.travel_packages.groups.show', $group)->with('success', __('travel_packages.done.'.$message, $values));
    }
}
