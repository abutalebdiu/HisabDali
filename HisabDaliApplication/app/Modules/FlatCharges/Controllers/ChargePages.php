<?php

namespace App\Modules\FlatCharges\Controllers;

use App\Modules\FlatCharges\Requests\ChargeRequest;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\FlatCharges\Support\Rates;
use App\Modules\Flats\Controllers\FlatPages;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\Flats;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;

/** What the pages of M50.02 share. Added by hand (batch 31). */
trait ChargePages
{
    use FlatPages;

    /** @return array<string, mixed> what every page needs */
    private function page(string $at): array
    {
        return ['at' => $at, 'may' => ['record' => Access::allows('community.building.charge.record'), 'manage' => Access::allows('community.building.charge.manage'), 'flats' => Access::allows('community.building.flat.view')]];
    }

    /**
     * The sums of a form for the ticked flats: the same, by size or own ones.
     *
     * @return array<string, ?int> flat id => paisa
     *
     * @throws \App\Modules\Flats\Support\FlatException not_flat, no_size, nobody
     */
    private static function sums(ChargeRequest $request, string $way): array
    {
        $flats = Flats::active(self::business())->keyBy(fn (Flat $f) => (string) $f->getKey())->only($request->picked());
        $flats->count() === count($request->picked()) || throw Charges::no('not_flat', [], 'pick');
        $own = $request->own();
        // An empty box beside a ticked flat: that flat stays as it is.
        $way === Rates::OWN && $flats = $flats->filter(fn (Flat $f) => isset($own[(string) $f->getKey()]));
        $flats->isEmpty() && throw Charges::no('nobody', [], 'pick');
        $sums = Rates::sums($flats->values(), $way, $request->paisa($way === Rates::SIZE ? 'rate' : 'charge'), $own);
        $without = $flats->filter(fn (Flat $f) => $sums[(string) $f->getKey()] === null);
        $without->isEmpty() || throw Charges::no('no_size', ['flats' => $without->map(fn (Flat $f) => $f->label())->implode(', ')], 'pick');

        return $sums;
    }

    private static function mayUndo(): bool
    {
        return Access::allows('community.building.charge.manage') && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse());
    }
}
