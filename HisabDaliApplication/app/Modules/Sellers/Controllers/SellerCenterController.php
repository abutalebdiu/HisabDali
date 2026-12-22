<?php

namespace App\Modules\Sellers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sellers\Models\SellerPaper;
use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\Sellers\Requests\SellerProfileRequest;
use App\Modules\Sellers\Support\Licences;
use App\Modules\Sellers\Support\SellerException;
use App\Modules\Sellers\Support\SellerPapers;
use App\Modules\Sellers\Support\Sellers;
use App\Modules\Sellers\Support\SellerSettings;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * M15.01 The seller's own side of the verification (/panel/seller): where
 * it stands and what is still needed, the details and papers, sending it.
 * Added by hand (batch 10). The admin's side is SellerProfileController.
 */
class SellerCenterController extends Controller
{
    public function show(): View
    {
        $business = CurrentBusiness::get();
        $profile = Sellers::for($business);

        return view('sellers::center.show', [
            'business' => $business,
            'profile' => $profile,
            'missing' => $profile !== null ? Sellers::missing($profile) : [],
            'papers' => $profile?->papers()->get()->keyBy('kind') ?? collect(),
            'needed' => SellerSettings::papersFor((string) ($profile?->seller_kind ?? Sellers::blank($business)->seller_kind)),
            'history' => $profile?->decisions()->with('actor')->limit(20)->get() ?? collect(),
            'why' => Sellers::whyNotPublish($business),
            'store' => SellerStores::for($business),
            'licences' => Licences::query($business)->with('outlet')->orderByDesc('created_at')->limit(5)->get(),
        ]);
    }

    public function edit(): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $profile = Sellers::for($business);

        if ($profile !== null && ! $profile->isEditable()) {
            return redirect()->route('panel.seller.show')
                ->with('error', __('sellers.errors.locked_'.($profile->status === SellerProfile::SUSPENDED ? 'suspended' : 'submitted')));
        }

        return view('sellers::center.edit', [
            'profile' => $profile ?? Sellers::blank($business),
            'papers' => $profile?->papers()->get()->keyBy('kind') ?? collect(),
            'kinds' => (array) SellerSettings::get('kinds'),
        ]);
    }

    public function update(SellerProfileRequest $request): RedirectResponse
    {
        try {
            $profile = Sellers::save(CurrentBusiness::get(), $request->details(), $request->papers(), $request->user()?->getKey());
        } catch (SellerException $e) {
            return redirect()->route('panel.seller.show')->with('error', $e->userMessage());
        }

        return redirect()->route('panel.seller.show')
            ->with('success', __($profile->is_recheck && ! $profile->isApproved() ? 'sellers.msg.saved_recheck' : 'sellers.msg.saved'));
    }

    public function submit(Request $request): RedirectResponse
    {
        try {
            Sellers::submit(CurrentBusiness::get(), $request->boolean('consent'), $request->user()?->getKey());
        } catch (SellerException $e) {
            return redirect()->route('panel.seller.show')->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.seller.show')->with('success', __('sellers.msg.submitted'));
    }

    /** The owner opens their own paper. Another business's paper is a 404. */
    public function paper(SellerPaper $sellerPaper): Response
    {
        abort_unless((string) $sellerPaper->profile?->business_id === (string) CurrentBusiness::id(), 404);

        return SellerPapers::response($sellerPaper);
    }
}
