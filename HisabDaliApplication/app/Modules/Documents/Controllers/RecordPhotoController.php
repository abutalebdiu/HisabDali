<?php

namespace App\Modules\Documents\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Modules\Documents\Requests\RecordPhotoRequest;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Documents\Support\RecordPhotoException;
use App\Modules\Documents\Support\RecordPhotos;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Photos of an entry (M13.13, M13.17, M41.02): the picture itself, more of
 * them later, and taking one away. The routes carry no single permission:
 * RecordPhotos asks for the rights on the record they hang on, and what a
 * person may not see is not there (404). Added by hand (batch 50).
 */
class RecordPhotoController extends Controller
{
    public function show(Document $document): StreamedResponse|Response
    {
        $this->recordOf($document);
        abort_unless(filled($document->file_path) && DocumentStore::disk()->exists($document->file_path), 404);
        $pdf = $document->isPdf();

        $headers = [
            'Content-Type' => $pdf ? 'application/pdf' : 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ];

        // Kept encrypted in the books of a home (batch 51).
        return $document->sealed ? response((string) DocumentStore::read($document), 200, $headers + ['Content-Disposition' => 'inline; filename="'.($pdf ? 'bill.pdf' : 'photo.jpg').'"'])
            : DocumentStore::disk()->response($document->file_path, $pdf ? 'bill.pdf' : 'photo.jpg', $headers, 'inline');
    }

    public function store(RecordPhotoRequest $request, string $type, string $record): RedirectResponse
    {
        $owner = RecordPhotos::record($type, $record);
        abort_unless($owner !== null && RecordPhotos::canView($owner), 404);
        abort_unless(RecordPhotos::canAdd($owner), 403, __('record_photos.errors.closed'));

        try {
            $count = RecordPhotos::add($owner, $request->photoFiles(), $request->validated('line'));
        } catch (RecordPhotoException $e) {
            return $this->toPhotos($owner)->withErrors([$e->field => $e->userMessage()], 'photos_'.$owner->getKey());
        }

        return $this->toPhotos($owner)->with('success', __('record_photos.added', ['count' => Display::number($count)]));
    }

    public function destroy(Request $request, Document $document): RedirectResponse
    {
        $owner = $this->recordOf($document);
        abort_unless(RecordPhotos::canRemove($document, $owner), 403, __('record_photos.errors.may_not_remove'));
        $reason = null;

        if (RecordPhotos::needsReason($owner)) {
            [$min, $max] = array_map(intval(...), array_values((array) RecordPhotos::get('reason')));
            $reason = is_string($request->input('photo_reason')) ? trim((string) BanglaInput::text($request->input('photo_reason'))) : '';

            if (mb_strlen($reason) < $min || mb_strlen($reason) > $max) {
                return $this->toPhotos($owner)->withErrors(['photos' => __('record_photos.errors.reason', ['min' => Display::number($min), 'max' => Display::number($max)])], 'photos_'.$owner->getKey());
            }
        }

        RecordPhotos::remove($document, $reason);

        return $this->toPhotos($owner)->with('success', __('record_photos.removed', ['days' => Display::number((int) config('hisabdali.documents.restore_days'))]));
    }

    /** The record of a photo this person may see, else 404: also for a paper of another kind, and for one that was taken away. */
    private function recordOf(Document $document): Model
    {
        abort_unless($document->isActive() && in_array($document->documentable_type, RecordPhotos::TYPES, true), 404);
        $record = RecordPhotos::record((string) $document->documentable_type, (string) $document->documentable_id);
        abort_unless($record !== null && RecordPhotos::canView($record), 404);

        return $record;
    }

    private function toPhotos(Model $record): RedirectResponse
    {
        return back(fallback: route('panel.home'))->withFragment('photos-'.$record->getKey());
    }
}
