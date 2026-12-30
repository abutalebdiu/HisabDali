<?php

namespace App\Modules\Documents\Support;

use App\Models\Business;
use App\Models\Document;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * M34.02 "নবায়ন": a new paper takes the place of an old one. Added by hand
 * (batch 11).
 *
 *  - renew(): keeps the new file(s) on the same record with the new dates
 *    (renews_id = the old paper) and marks the old one, with its pages, as
 *    renewed. The old paper is not removed: it stays as history on the new
 *    one's page, with no more reminders;
 *  - when the new paper is removed (archive) and nothing else replaced the
 *    old one, the old one counts again; restoring the new one turns that
 *    back (called by DocumentStore).
 */
final class Renewals
{
    /**
     * @param  list<UploadedFile>  $files
     * @param  array<string, mixed>  $meta  title, number, dates and notes of the new paper; the kind stays
     */
    public static function renew(Document $old, Model $owner, array $files, array $meta, Business $business): Document
    {
        return DB::transaction(function () use ($old, $owner, $files, $meta, $business) {
            $new = null;

            foreach ($files as $file) {
                $saved = DocumentStore::store($file, $owner, ['kind' => (string) $old->kind] + $meta, $business, $new, $new === null ? $old : null);
                $new ??= $saved;
            }

            self::mark($old, true);
            Audit::record('core.document.document.renewed', $new,
                summary: __('documents.expiry.audit.renewed', ['title' => DocumentStore::logged($new)], 'bn'),
                changes: ['expires_on' => [$old->expires_on?->toDateString(), $new->expires_on?->toDateString()]],
                meta: ['renews' => (string) $old->getKey()], business: $business);
            // M37.02 (batch 21): the last day of a driver's licence.
            \App\Modules\Drivers\Support\LicencePaper::follow($new);
            \App\Modules\Travellers\Support\TravellerPapers::follow($new);

            return $new;
        });
    }

    /** May this paper be renewed now? Its owner record must take new papers too (DocumentOwners::acceptsNew). */
    public static function canRenew(Document $document): bool
    {
        return $document->isActive() && ! $document->isRenewed() && ! $document->isPhoto() && $document->page_of_id === null;
    }

    /** The first page was removed: the next page stands for the paper, so it is still listed and reminded. */
    public static function firstPageRemoved(Document $first): void
    {
        $next = $first->pages()->active()->orderBy('created_at')->orderBy('id')->first();

        if ($next === null) {
            return;
        }

        $next->forceFill(['page_of_id' => null, 'renews_id' => $first->renews_id])->save();
        $first->pages()->active()->whereKeyNot($next->getKey())->get()
            ->each(fn (Document $page) => $page->forceFill(['page_of_id' => $next->getKey()])->save());
    }

    public static function newOneRemoved(Document $new): void
    {
        $old = $new->renews_id ? $new->renews()->first() : null;

        if ($old !== null && ! Document::query()->withoutGlobalScope('business')->active()
            ->where('renews_id', $old->getKey())->whereKeyNot($new->getKey())->exists()) {
            self::mark($old, false);
        }
    }

    public static function newOneBack(Document $new): void
    {
        $old = $new->renews_id ? $new->renews()->first() : null;

        if ($old !== null && ! $old->isRenewed()) {
            self::mark($old, true);
        }
    }

    /** The older papers this one replaced, newest first. @return list<Document> */
    public static function history(Document $document, int $max = 20): array
    {
        $out = [];
        $seen = [(string) $document->getKey() => true];

        while ($document->renews_id && count($out) < $max) {
            $document = $document->renews()->first();

            if ($document === null || isset($seen[(string) $document->getKey()])) {
                break;
            }

            $seen[(string) $document->getKey()] = true;
            $out[] = $document;
        }

        return $out;
    }

    /** The paper that replaced this one, or null. */
    public static function newer(Document $document): ?Document
    {
        return $document->isRenewed() ? $document->renewals()->active()->latest()->first() : null;
    }

    private static function mark(Document $old, bool $renewed): void
    {
        $at = $renewed ? now() : null;

        foreach ([$old, ...$old->pages()->get()] as $paper) {
            $paper->forceFill(['renewed_at' => $at])->save();
        }
    }
}
