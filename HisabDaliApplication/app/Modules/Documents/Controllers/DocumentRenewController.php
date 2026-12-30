<?php

namespace App\Modules\Documents\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Modules\Documents\Requests\DocumentRenewRequest;
use App\Modules\Documents\Support\DocumentOwners;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Documents\Support\DocumentTypes;
use App\Modules\Documents\Support\LicencePapers;
use App\Modules\Documents\Support\Renewals;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M34.02 "নবায়ন করুন": the new paper in place of the old one, and the
 * switch that stops reminders of one paper. Added by hand (batch 11).
 * The route finds the paper in the open business; here the person must also
 * see the record it belongs to, and that record must still be in use.
 */
class DocumentRenewController extends Controller
{
    public function create(Document $document): View|RedirectResponse
    {
        $owner = $this->owner($document);

        if (! Renewals::canRenew($document) || ! DocumentOwners::acceptsNew($owner)) {
            return redirect()->route('panel.documents.show', $document)->with('error', __('documents.expiry.errors.cannot_renew'));
        }

        // A seller licence is renewed where the admin checks it.
        if ($this->isLicence($document)) {
            return redirect()->route('panel.documents.show', $document)->with('error', __('documents.expiry.licence_note'));
        }

        return view('documents::expiry.renew', [
            'document' => $document,
            'owner' => $owner,
            'type' => DocumentTypes::find((string) $document->kind),
            'storage' => ['percent' => DocumentStore::usedPercent(CurrentBusiness::get())],
        ]);
    }

    public function store(DocumentRenewRequest $request, Document $document): RedirectResponse
    {
        $owner = $this->owner($document);
        abort_if($this->isLicence($document), 404);

        $meta = collect($request->validated())->only(['title', 'number', 'taken_on', 'expires_on', 'notes'])->all();
        $new = Renewals::renew($document, $owner, $request->uploadedFiles(), $meta, CurrentBusiness::get());

        return redirect()->route('panel.documents.show', $new)->with('success', __('documents.expiry.renewed', ['title' => $new->displayTitle()]));
    }

    /** "আর মনে করাবেন না" / "আবার মনে করান". */
    public function watch(Request $request, Document $document): RedirectResponse
    {
        $this->owner($document);
        abort_unless($document->isActive(), 404);

        $on = $request->boolean('watch');

        if ((bool) $document->expiry_watch !== $on) {
            $document->forceFill(['expiry_watch' => $on])->save();
            Audit::record('core.document.document.updated', $document, summary: __('documents.expiry.audit.'.($on ? 'watch_on' : 'watch_off'), ['title' => DocumentStore::logged($document)], 'bn'),
                changes: ['expiry_watch' => [! $on, $on]]);
        }

        return redirect()->route('panel.documents.show', $document)->with('success', __('documents.expiry.'.($on ? 'watch_on' : 'watch_off')));
    }

    private function owner(Document $document): Model
    {
        $owner = $document->owner();
        abort_unless($owner !== null && DocumentOwners::canView($owner) && DocumentOwners::canChange($owner) && \App\Modules\RentTerms\Support\Deeds::mayOpen($document, \App\Support\Access\Access::allows(...))
            && \App\Modules\Documents\Support\IdentityDocs::mayOpen($document, \App\Support\Access\Access::allows(...)), 404);

        return $owner;
    }

    private function isLicence(Document $document): bool
    {
        return LicencePapers::among([(string) $document->getKey()], CurrentBusiness::get()) !== [];
    }
}
