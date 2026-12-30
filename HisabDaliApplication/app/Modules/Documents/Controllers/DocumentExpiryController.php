<?php

namespace App\Modules\Documents\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Modules\Documents\Requests\ExpirySettingsRequest;
use App\Modules\Documents\Support\DocumentOwners;
use App\Modules\Documents\Support\DocumentSettings;
use App\Modules\Documents\Support\DocumentTypes;
use App\Modules\Documents\Support\DocumentVisibility;
use App\Modules\Documents\Support\ExpiryList;
use App\Modules\Documents\Support\ExpiryMath;
use App\Modules\Documents\Support\LicencePapers;
use App\Modules\Sms\Support\SmsWallet;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M34.04 "কাগজের মেয়াদ": papers that ended, end soon or have no end date
 * yet, with filters, a CSV and a print page; and the owner's reminder
 * choices (M34.02). Added by hand (batch 11). What counts is decided in
 * ExpiryList, so the numbers here and on the dashboard card agree.
 */
class DocumentExpiryController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $visible = ExpiryList::visible($business);
        $filters = $this->filters($request);

        $documents = ExpiryList::ordered($this->query(clone $visible, $filters))
            ->paginate((int) DocumentSettings::get('per_page'))->withQueryString();
        $ids = $documents->getCollection()->map(fn (Document $d) => (string) $d->getKey())->all();

        return view('documents::expiry.index', [
            'documents' => $documents,
            'owners' => DocumentOwners::map($documents->getCollection(), (string) $business->getKey()),
            'licences' => LicencePapers::among($ids, $business),
            'counts' => ExpiryList::counts($visible),
            'filters' => $filters,
            'kinds' => array_diff_key(DocumentTypes::options(), [Document::PHOTO => 1]),
            'ownerTypes' => DocumentVisibility::types(fn (string $key) => Access::allows($key)),
            'choices' => DocumentSettings::forBusiness($business),
        ]);
    }

    /** CSV of the filtered list. UTF-8 with BOM so spreadsheet apps read Bangla. */
    public function export(Request $request): StreamedResponse
    {
        $business = CurrentBusiness::get();
        $documents = $this->rows($request);
        $owners = DocumentOwners::map($documents, (string) $business->getKey());
        $this->audit('csv', $documents->count());

        return response()->streamDownload(function () use ($documents, $owners) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv::put($out, [
                __('documents.fields.title'), __('documents.fields.kind'), __('documents.fields.number'), __('documents.fields.owner'),
                __('documents.fields.taken_on'), __('documents.fields.expires_on'), __('documents.expiry.days_left'),
            ]);

            foreach ($documents as $document) {
                $owner = $owners[$document->documentable_type.':'.$document->documentable_id] ?? null;
                \App\Support\Csv::put($out, array_map(self::plainCell(...), [
                    $document->displayTitle(),
                    Document::kindLabel((string) $document->kind),
                    (string) $document->number,
                    DocumentOwners::label($owner),
                    (string) $document->taken_on?->format('Y-m-d'),
                    (string) $document->expires_on?->format('Y-m-d'),
                    (string) $document->daysLeft(),
                ]));
            }

            fclose($out);
        }, 'document-expiry-'.DocumentSettings::today().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function print(Request $request): View
    {
        $business = CurrentBusiness::get();
        $documents = $this->rows($request);
        $this->audit('print', $documents->count());

        return view('documents::expiry.print', [
            'business' => $business,
            'documents' => $documents,
            'owners' => DocumentOwners::map($documents, (string) $business->getKey()),
            'filters' => $this->filters($request),
            'back' => route('panel.documents.expiry', array_filter($this->filters($request), fn ($v) => $v !== '')),
        ]);
    }

    public function settings(): View
    {
        $business = CurrentBusiness::get();

        return view('documents::expiry.settings', [
            'choices' => DocumentSettings::forBusiness($business),
            'general' => ExpiryMath::daysText((array) DocumentSettings::get('remind_days')),
            'smsBalance' => SmsWallet::balance($business),
            'types' => DocumentTypes::all()->filter(fn ($t) => $t->isActive() && $t->has_expiry && $t->remindDays() !== []),
        ]);
    }

    public function updateSettings(ExpirySettingsRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $before = (array) $business->settings;
        $new = $request->choices();
        $old = $before[DocumentSettings::KEY] ?? null;

        if ($old != $new) {
            $business->forceFill(['settings' => [...$before, DocumentSettings::KEY => $new]])->save();
            Audit::record('core.document.expiry.settings_updated', $business, summary: __('documents.expiry.audit.settings', [], 'bn'),
                changes: [DocumentSettings::KEY => [$old, $new]], business: $business);
        }

        return redirect()->route('panel.documents.expiry_settings')->with('success', __('documents.expiry.settings.saved'));
    }

    /** @return array{state: string, kind: string, owner_type: string, q: string} */
    private function filters(Request $request): array
    {
        $one = fn (string $key, array $allowed): string => in_array((string) $request->query($key), $allowed, true) ? (string) $request->query($key) : '';

        return [
            'state' => $one('state', ExpiryList::states()),
            'kind' => $one('kind', array_map('strval', array_keys(DocumentTypes::options()))),
            'owner_type' => $one('owner_type', array_keys(Document::OWNER_TYPES)),
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 100),
        ];
    }

    private function query(Builder $visible, array $filters): Builder
    {
        return ExpiryList::state($visible, $filters['state'])
            ->when($filters['kind'] !== '', fn (Builder $q) => $q->where('kind', $filters['kind']))
            ->when($filters['owner_type'] !== '', fn (Builder $q) => $q->where('documentable_type', $filters['owner_type']))
            ->search($filters['q']);
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Document> */
    private function rows(Request $request)
    {
        return ExpiryList::ordered($this->query(ExpiryList::visible(CurrentBusiness::get()), $this->filters($request)))
            ->limit((int) DocumentSettings::get('export_max_rows'))->get();
    }

    private function audit(string $format, int $rows): void
    {
        Audit::record('core.document.expiry.exported', summary: __('documents.expiry.audit.exported', ['rows' => Display::number($rows)], 'bn'),
            meta: ['format' => $format, 'rows' => $rows]);
    }

    /** A typed title that starts like a formula is kept as text by spreadsheet apps. */
    private static function plainCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 && ! is_numeric($value) ? "'".$value : $value;
    }
}
