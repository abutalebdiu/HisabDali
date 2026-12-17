<?php

namespace App\Modules\Vat\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Party;
use App\Modules\Vat\Support\VatParties;
use App\Modules\Vat\Support\VatSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * M13.18 The BIN of buyers and suppliers, printed on the tax invoice and
 * the registers. One page lists the parties with a BIN box each; Bangla
 * digits and dashes are accepted. Saving keeps only changed rows
 * (vat_party_bins) and audits each. Written by hand.
 */
class VatPartyController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $search = (string) $request->query('q', '');

        $parties = Party::query()
            ->where('status', Party::ACTIVE)
            ->search($search)
            ->orderBy('name')
            ->paginate((int) VatSettings::get('items_per_page'))
            ->withQueryString();

        return view('vat::parties.index', [
            'parties' => $parties,
            'bins' => VatParties::bins($business, $parties->getCollection()->pluck('id')->map(fn ($id) => (string) $id)->all()),
            'search' => $search,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $data = $request->validate([
            'bins' => ['array', 'max:500'],
            'bins.*' => ['nullable', 'string', 'max:30'],
        ]);

        $wanted = [];
        $errors = [];
        foreach ((array) ($data['bins'] ?? []) as $partyId => $raw) {
            $bin = VatParties::clean($raw);
            if ($bin !== null && ! VatParties::valid($bin)) {
                [$min, $max] = VatSettings::range('bin_digits');
                $errors['bins.'.$partyId] = __('vat.errors.bin', ['min' => $min, 'max' => $max]);

                continue;
            }
            $wanted[(string) $partyId] = $bin;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $own = Party::query()->whereIn('id', array_keys($wanted))->pluck('id')->map(fn ($id) => (string) $id)->all();
        $now = VatParties::bins($business, $own);
        $userId = (string) $request->user()->getKey();
        $changed = 0;
        foreach ($own as $partyId) {
            if (($now[$partyId] ?? null) !== $wanted[$partyId]) {
                VatParties::setBin($business, $partyId, $wanted[$partyId], $userId);
                $changed++;
            }
        }

        return back()->with('success', __('vat.parties.saved', ['count' => \App\Support\Display::number($changed)]));
    }
}
