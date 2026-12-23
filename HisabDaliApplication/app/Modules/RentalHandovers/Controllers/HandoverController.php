<?php

namespace App\Modules\RentalHandovers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\RentalHandovers\Models\RentalHandover;
use App\Modules\RentalHandovers\Requests\HandoverRequest;
use App\Modules\RentalHandovers\Requests\UndoRequest;
use App\Modules\RentalHandovers\Support\Extras;
use App\Modules\RentalHandovers\Support\HandoverPhotos;
use App\Modules\RentalHandovers\Support\Handovers;
use App\Modules\RentalHandovers\Support\HandoverSettings;
use App\Modules\RentalHandovers\Support\HandoverWords;
use App\Modules\Rentals\Models\Rental;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M39.02 Giving a rented vehicle, taking it back, both sides beside each other, the paper to sign by hand, and undoing one. Added by hand (batch 24). */
class HandoverController extends Controller
{
    use Refuses;

    public function show(Rental $rental): View
    {
        $rental->load(['operation', 'asset', 'party', 'invoice']);
        $sides = Handovers::of($rental);
        $may = Access::allows('transport.rental.handover.manage');

        return view('rental_handovers::handovers.show', [
            'rental' => $rental, 'sides' => $sides, 'may' => $may, 'tank' => HandoverWords::tank($rental->asset), 'ran' => Handovers::ran($sides['out'], $sides['back']),
            'late' => $sides['back'] === null ? 0 : Extras::lateMinutes($rental, $sides['back']),
            'undone' => RentalHandover::query()->where('operation_id', $rental->getKey())->whereNotNull('undone_at')->with('undoer:id,name')->orderByDesc('undone_at')->limit(10)->get(),
        ]);
    }

    public function out(Rental $rental): View|RedirectResponse
    {
        return $this->form($rental, RentalHandover::OUT);
    }

    public function back(Rental $rental): View|RedirectResponse
    {
        return $this->form($rental, RentalHandover::BACK);
    }

    public function storeOut(HandoverRequest $request, Rental $rental): RedirectResponse
    {
        return $this->store($request, $rental, RentalHandover::OUT);
    }

    public function storeBack(HandoverRequest $request, Rental $rental): RedirectResponse
    {
        return $this->store($request, $rental, RentalHandover::BACK);
    }

    public function undo(UndoRequest $request, RentalHandover $handover): RedirectResponse
    {
        return $this->doing(function () use ($request, $handover) {
            Handovers::undo($handover, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.rentals.show', $handover->operation_id)->with('success', __('rental_handovers.done.undone_'.$handover->side));
        });
    }

    /** Both lists on paper with lines to sign by hand; what is not written yet is left open to fill in with a pen. */
    public function paper(Rental $rental): View
    {
        $business = CurrentBusiness::get();
        $rental->load(['operation', 'asset', 'party']);
        $layout = PrintLayout::for($business, 'receipt', null, 'a4');
        $sides = Handovers::of($rental);

        return view('rental_handovers::handovers.paper', [
            'layout' => ['show_signature' => false] + $layout, 'title' => __('rental_handovers.paper.title', [], $layout['language']), 'docNumber' => (string) $rental->operation->code, 'docDate' => now('Asia/Dhaka')->format('d/m/Y'),
            'rental' => $rental, 'sides' => $sides, 'tank' => HandoverWords::tank($rental->asset), 'things' => $sides['out'] === null ? HandoverSettings::list($business) : (array) $sides['out']->things,
        ]);
    }

    private function form(Rental $rental, string $side): View|RedirectResponse
    {
        $rental->load(['operation', 'asset', 'party', 'driver.party']);

        if ($rental->state !== ($side === RentalHandover::OUT ? Rental::PLANNED : Rental::ACTIVE)) {
            return redirect()->route('panel.rentals.show', $rental)->with('error', __('rental_handovers.errors.'.($side === RentalHandover::OUT ? 'not_planned' : 'not_out')));
        }

        $business = CurrentBusiness::get();
        $out = $side === RentalHandover::BACK ? Handovers::of($rental)['out'] : null;
        $now = CarbonImmutable::now('Asia/Dhaka');
        $customer = $rental->driver?->displayName() ?? $rental->party->name;
        $mine = (string) request()->user()->name;

        return view('rental_handovers::handovers.form', [
            'rental' => $rental, 'side' => $side, 'out' => $out, 'before' => Handovers::lastUndone($rental, $side), 'things' => Handovers::things($business, $side, $out), 'tank' => HandoverWords::tank($rental->asset),
            'meter' => Readings::of($rental->asset)['km'] ?? null, 'now' => $now->format('Y-m-d\TH:i'), 'papers' => $side === RentalHandover::OUT ? Handovers::papers($rental, $business, $now) : ['over' => [], 'ends' => []],
            // Another booking of the same vehicle that comes first, when this one goes out early.
            'first' => $side === RentalHandover::OUT ? Rental::query()->where('asset_id', $rental->asset_id)->whereKeyNot($rental->getKey())->where('state', Rental::PLANNED)->where('from_at', '<', $rental->from_at)->where('to_at', '>', $now)->orderBy('from_at')->with('operation')->first() : null,
            'giver' => $side === RentalHandover::OUT ? $mine : ($out?->taker ?? $customer), 'taker' => $side === RentalHandover::OUT ? $customer : $mine, 'key' => (string) Str::uuid(), 'max' => (int) HandoverSettings::get('photos_max'),
        ]);
    }

    private function store(HandoverRequest $request, Rental $rental, string $side): RedirectResponse
    {
        return $this->doing(function () use ($request, $rental, $side) {
            $userId = (string) $request->user()->getKey();
            $handover = Handovers::write($rental, $side, $request->details(), $userId);
            // Sent twice: the pictures of the first time are there already.
            $problems = $handover->wasRecentlyCreated ? HandoverPhotos::add($handover->load('rental'), $request->pictures(), $userId) : [];
            $rental = $rental->fresh(['asset']);
            $extras = $handover->side === RentalHandover::BACK && ($out = Handovers::of($rental)['out']) !== null && Extras::lines($rental, $out, $handover, CurrentBusiness::get()) !== [];
            $to = $extras && $handover->extras_at === null ? redirect()->route('panel.rental_handovers.extras', $rental) : redirect()->route('panel.rentals.show', $rental);

            return $to->with('success', __('rental_handovers.done.'.$handover->side))->with('photo_problems', $problems);
        });
    }
}
