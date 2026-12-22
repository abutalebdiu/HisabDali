<?php

namespace App\Modules\Sellers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sellers\Models\SellerPaper;
use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\Sellers\Requests\SellerDecisionRequest;
use App\Modules\Sellers\Requests\SellerRevealRequest;
use App\Modules\Sellers\Support\Licences;
use App\Modules\Sellers\Support\SellerException;
use App\Modules\Sellers\Support\SellerPapers;
use App\Modules\Sellers\Support\Sellers;
use App\Modules\Sellers\Support\SellerSettings;
use App\Modules\SystemHealth\Support\StepUp;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * M24.05 Seller verification, the admin's side (/admin/sellers). Generated
 * by "php artisan hisab:crud sellers", then hand-edited (Added by hand,
 * batch 10): no add, edit or delete; the queue by status (longest waiting
 * first), one application with its papers, licences, history and warnings
 * (the same NID or the same file at another seller), the decisions with a
 * reason, a paper opened (audited), and the full NID and mobile after a
 * reason and a fresh authenticator code (audited).
 */
class SellerProfileController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = in_array($request->query('status'), SellerProfile::STATUSES, true) ? (string) $request->query('status') : SellerProfile::SUBMITTED;
        $kind = in_array($request->query('kind'), SellerProfile::KINDS, true) ? (string) $request->query('kind') : '';

        $sellers = SellerProfile::query()
            ->with('business')
            ->where('status', $status)
            ->when($kind !== '', fn ($q) => $q->where('seller_kind', $kind))
            ->search($search)
            ->orderBy('submitted_at', $status === SellerProfile::SUBMITTED ? 'asc' : 'desc')
            ->paginate((int) SellerSettings::get('per_page'))
            ->withQueryString();

        $counts = SellerProfile::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('sellers::sellers.index', [
            'sellers' => $sellers,
            'search' => $search,
            'status' => $status,
            'kind' => $kind,
            'counts' => collect(SellerProfile::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
        ]);
    }

    public function show(SellerProfile $sellerProfile): View
    {
        return view('sellers::sellers.show', $this->showData($sellerProfile));
    }

    public function decide(SellerDecisionRequest $request, SellerProfile $sellerProfile): RedirectResponse
    {
        try {
            Sellers::decide($sellerProfile, (string) $request->validated('decision'), (string) $request->validated('reason'), (string) $request->user('admin')->getKey());
        } catch (SellerException $e) {
            return redirect()->route('admin.sellers.show', $sellerProfile)->withInput()->withErrors(['reason' => $e->userMessage()]);
        }

        return redirect()->route('admin.sellers.show', $sellerProfile)
            ->with('success', __('sellers.review.done.'.$request->validated('decision')));
    }

    /** The full numbers for this one page view, never kept in the page's address. */
    public function reveal(SellerRevealRequest $request, SellerProfile $sellerProfile): View|RedirectResponse
    {
        if (SellerSettings::get('reveal_needs_code') && ! StepUp::verify($request->user('admin'), (string) $request->validated('code'))) {
            return redirect()->route('admin.sellers.show', $sellerProfile)->withErrors(['code' => __('sellers.reveal.wrong_code')]);
        }

        Audit::record('admin.seller.revealed', $sellerProfile,
            summary: __('sellers.audit.revealed', ['number' => $sellerProfile->application_no], 'bn'),
            meta: ['reason' => $request->validated('reveal_reason')], business: $sellerProfile->business ?? false);

        return view('sellers::sellers.show', ['revealed' => true] + $this->showData($sellerProfile));
    }

    /** One private paper, decrypted for this view only; every opening is audited. */
    public function paper(SellerProfile $sellerProfile, SellerPaper $sellerPaper): Response
    {
        abort_unless((string) $sellerPaper->seller_profile_id === (string) $sellerProfile->getKey(), 404);

        Audit::record('admin.seller.paper_viewed', $sellerProfile,
            summary: __('sellers.audit.paper_viewed', ['number' => $sellerProfile->application_no, 'paper' => __('sellers.papers.'.$sellerPaper->kind, [], 'bn')], 'bn'),
            meta: ['paper_id' => (string) $sellerPaper->getKey(), 'kind' => $sellerPaper->kind], business: $sellerProfile->business ?? false);

        return SellerPapers::response($sellerPaper);
    }

    /** @return array<string, mixed> */
    private function showData(SellerProfile $profile): array
    {
        $profile->load(['business.owner', 'decider']);

        return [
            'profile' => $profile,
            'papers' => $profile->papers()->get()->keyBy('kind'),
            'needed' => SellerSettings::papersFor((string) $profile->seller_kind),
            'missing' => Sellers::missing($profile),
            'licences' => $profile->business ? Licences::query($profile->business)->with('outlet')->orderByDesc('created_at')->get() : collect(),
            'history' => $profile->decisions()->with('actor')->get(),
            'sameNid' => Sellers::sameNid($profile),
            'reused' => Sellers::reusedPapers($profile),
            'decisions' => array_values(array_filter(Sellers::DECISIONS, fn ($d) => Sellers::canDecide($profile, $d))),
            'needsCode' => (bool) SellerSettings::get('reveal_needs_code'),
            'revealed' => false,
        ];
    }
}
