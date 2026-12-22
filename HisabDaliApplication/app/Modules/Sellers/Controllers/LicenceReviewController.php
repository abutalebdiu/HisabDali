<?php

namespace App\Modules\Sellers\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Sellers\Models\SellerLicence;
use App\Modules\Sellers\Requests\SellerDecisionRequest;
use App\Modules\Sellers\Support\Licences;
use App\Modules\Sellers\Support\SellerException;
use App\Modules\Sellers\Support\Sellers;
use App\Modules\Sellers\Support\SellerSettings;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M24.05 / M15.02 The licences waiting for the admin
 * (/admin/seller-licences): the queue by status and type, one licence with
 * its paper and history, and the decisions with a reason. Added by hand
 * (batch 10). The seller's own pages are SellerLicenceController.
 */
class LicenceReviewController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = in_array($request->query('status'), SellerLicence::STATUSES, true) ? (string) $request->query('status') : SellerLicence::SUBMITTED;
        $type = in_array($request->query('type'), SellerLicence::TYPES, true) ? (string) $request->query('type') : '';
        $base = fn () => SellerLicence::query()->withoutGlobalScope('business');

        $licences = $base()
            ->with(['business', 'outlet'])
            ->where('status', $status)
            ->when($type !== '', fn ($q) => $q->where('licence_type', $type))
            ->search($search)
            ->orderBy($status === SellerLicence::SUBMITTED ? 'submitted_at' : 'expires_on')
            ->paginate((int) SellerSettings::get('per_page'))
            ->withQueryString();

        $counts = $base()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('sellers::licence_review.index', [
            'licences' => $licences,
            'search' => $search,
            'status' => $status,
            'type' => $type,
            'counts' => collect(SellerLicence::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
        ]);
    }

    public function show(string $sellerLicence): View
    {
        $licence = $this->find($sellerLicence)->load(['business.owner', 'outlet', 'document', 'decider', 'renews']);

        return view('sellers::licence_review.show', [
            'licence' => $licence,
            'profile' => $licence->business instanceof Business ? Sellers::for($licence->business) : null,
            'history' => $licence->decisions()->with('actor')->get(),
            'usedElsewhere' => Licences::usedElsewhere($licence),
            'decisions' => array_values(array_filter(Licences::DECISIONS, fn ($d) => Licences::canDecide($licence, $d))),
        ]);
    }

    public function decide(SellerDecisionRequest $request, string $sellerLicence): RedirectResponse
    {
        $licence = $this->find($sellerLicence);

        try {
            Licences::decide($licence, (string) $request->validated('decision'), (string) $request->validated('reason'), (string) $request->user('admin')->getKey());
        } catch (SellerException $e) {
            return redirect()->route('admin.seller_licences.show', $licence->getKey())->withInput()->withErrors(['reason' => $e->userMessage()]);
        }

        return redirect()->route('admin.seller_licences.show', $licence->getKey())
            ->with('success', __('seller_licences.review.done.'.$request->validated('decision')));
    }

    /** The licence paper (an M34 document of the seller), shown in the page only and audited. */
    public function paper(string $sellerLicence): StreamedResponse
    {
        $licence = $this->find($sellerLicence);
        $document = $licence->document;
        abort_if($document === null || $document->isPurged() || ! DocumentStore::disk()->exists($document->file_path), 404);

        Audit::record('admin.seller.licence_paper_viewed', $licence,
            summary: __('seller_licences.audit.paper_viewed', ['licence' => $licence->auditLabel()], 'bn'),
            meta: ['document_id' => (string) $document->getKey()], business: (string) $licence->business_id);

        return DocumentStore::disk()->response($document->file_path, null, [
            'Content-Type' => $document->mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /** Found by hand: the model's own route binding sees only the business open in the panel. */
    private function find(string $id): SellerLicence
    {
        return SellerLicence::query()->withoutGlobalScope('business')->findOrFail($id);
    }
}
