<?php

namespace App\Modules\Documents\Support;

use App\Models\Business;
use App\Models\Document;
use App\Support\Audit\Audit;
use App\Support\Security\SensitiveData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * M34.01 Where document files live and how they come and go (SRS R1
 * Part 3a M34.01). Added by hand.
 *
 *  - Files sit on the private disk config('hisabdali.documents.disk')
 *    ("local", storage/app/private) under businesses/{business}/documents/
 *    {yyyy}/{mm}/{uuid}.{ext}; never on the public disk, never linked
 *    directly. They are read only through DocumentController::file, which
 *    checks the person's right first (FR-M34.01-05).
 *  - One row per file. The same file (sha256) twice on one owner is
 *    refused by the form (M25.03).
 *  - Storage per business: the size of files not purged; at the quota new
 *    files are refused (FR-M34.01-09, BR-M34.01-03).
 *  - Remove = archive, restorable for restore_days; purge() deletes the
 *    files after that and keeps the details (FR-M34.01-07).
 */
class DocumentStore
{
    /** Owner types whose files are kept encrypted: the picture of a passport is the number itself (M44.02, batch 27). */
    public const SEALED = ['traveller', 'my_paper'];

    public static function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk((string) config('hisabdali.documents.disk'));
    }

    /**
     * Keep one uploaded file for an owner record.
     *
     * Batch 11 (M34.02): $pageOf makes it a further page of that paper;
     * $renews is the older paper it replaces (use Renewals::renew()).
     *
     * @param  array{kind: string, title?: ?string, number?: ?string, taken_on?: ?string, expires_on?: ?string, notes?: ?string, identity?: bool}  $meta
     */
    public static function store(UploadedFile $file, Model $owner, array $meta, Business $business, ?Document $pageOf = null, ?Document $renews = null): Document
    {
        $type = Document::ownerTypeOf($owner);
        $id = (string) Str::uuid7();
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
        $folder = 'businesses/'.$business->getKey().'/documents/'.now('Asia/Dhaka')->format('Y/m');
        $sha = hash_file('sha256', $file->getRealPath()) ?: null;
        $size = (int) $file->getSize();
        $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType());
        // Batch 51: so are photos of an entry in the books of a home, as its receipts are (HomeMoney\Support\Receipts).
        $sealed = in_array($type, self::SEALED, true) || (in_array($type, RecordPhotos::TYPES, true) && \App\Modules\Home\Support\Home::isPrivate($business));

        $path = $sealed
            ? (self::disk()->put($folder.'/'.$id.'.'.$ext, SensitiveData::encrypt((string) $file->get())) ? $folder.'/'.$id.'.'.$ext : false)
            : self::disk()->putFileAs($folder, $file, $id.'.'.$ext);

        if ($path === false) {
            throw new \RuntimeException('Document file could not be stored.');
        }

        try {
            return DB::transaction(function () use ($id, $path, $file, $owner, $type, $meta, $business, $sha, $size, $mime, $pageOf, $renews, $sealed, $ext) {
                $document = new Document([
                    'kind' => $meta['kind'],
                    'title' => $meta['title'] ?? null,
                    // The number of a sealed paper has no place in a plain column.
                    'number' => $sealed ? null : ($meta['number'] ?? null),
                    'taken_on' => $meta['taken_on'] ?? null,
                    'expires_on' => $meta['expires_on'] ?? null,
                    'notes' => $meta['notes'] ?? null,
                ]);
                $document->forceFill([
                    'id' => $id,
                    'business_id' => $business->getKey(),
                    'documentable_type' => $type,
                    'documentable_id' => (string) $owner->getKey(),
                    'file_path' => $path,
                    // People name a file after the number on it.
                    'original_name' => $sealed ? $meta['kind'].'.'.$ext : mb_substr($file->getClientOriginalName(), 0, 200),
                    'sealed' => $sealed,
                    // Batch 51: one file named so makes the whole paper a copy of an identity paper.
                    'identity' => (bool) ($meta['identity'] ?? false) || (bool) $pageOf?->identity || (bool) $renews?->identity,
                    'mime' => $mime,
                    'size_bytes' => $size,
                    'sha256' => $sha,
                    'page_of_id' => $pageOf?->getKey(),
                    'renews_id' => $renews?->getKey(),
                    'created_by' => auth()->id(),
                ])->save();

                Audit::record('core.document.document.created', $document, summary: __('documents.audit.created', ['title' => self::logged($document)]),
                    meta: ['owner_type' => $type, 'owner_id' => (string) $owner->getKey(), 'kind' => $type === 'my_paper' || $document->identity ? null : $document->kind, 'size_bytes' => $size], business: $business);

                return $document;
            });
        } catch (\Throwable $e) {
            // The row was not saved: do not leave the file behind.
            self::disk()->delete($path);

            throw $e;
        }
    }

    /** The name of a paper for the log; which own paper a person keeps (M56.02, batch 34) is not for who may read the log. */
    public static function logged(Document $document): string
    {
        // Batch 51: whose identity paper is kept is told by its page, not by the log.
        if ($document->identity && ! in_array($document->documentable_type, self::SEALED, true)) {
            return (string) __('documents.identity.paper');
        }

        return $document->documentable_type === 'my_paper' ? (string) __('documents.owner_types.my_paper') : $document->displayTitle();
    }

    /** What is in the file, opened when it is sealed; null when it is gone. */
    public static function read(Document $document): ?string
    {
        $bytes = $document->file_path ? self::disk()->get($document->file_path) : null;

        return $bytes !== null && $document->sealed ? SensitiveData::decrypt($bytes) : $bytes;
    }

    /** Bytes kept for a business (files not purged; archived ones still take room until purged). */
    public static function usedBytes(Business $business): int
    {
        return (int) Document::query()->withoutGlobalScope('business')
            ->where('business_id', $business->getKey())->whereNull('purged_at')->sum('size_bytes');
    }

    public static function quotaBytes(): int
    {
        return (int) config('hisabdali.documents.quota_bytes');
    }

    /** Whole percent of the quota used. */
    public static function usedPercent(Business $business): int
    {
        $quota = self::quotaBytes();

        return $quota > 0 ? (int) floor(self::usedBytes($business) * 100 / $quota) : 0;
    }

    /** True when $bytes more would pass the quota (BR-M34.01-03). */
    public static function wouldOverflow(Business $business, int $bytes): bool
    {
        $quota = self::quotaBytes();

        return $quota > 0 && self::usedBytes($business) + $bytes > $quota;
    }

    /** "মুছুন": move to the removed list (FR-M34.01-07). @param array<string, mixed> $meta more for the log */
    public static function archive(Document $document, array $meta = []): void
    {
        if (! $document->isActive()) {
            return;
        }

        $document->forceFill(['status' => Document::ARCHIVED, 'archived_at' => now(), 'archived_by' => auth()->id()])->save();
        Audit::record('core.document.document.archived', $document, summary: __('documents.archived', ['title' => self::logged($document)]),
            changes: ['status' => [Document::ACTIVE, Document::ARCHIVED]], meta: $meta);
        Renewals::firstPageRemoved($document);
        Renewals::newOneRemoved($document);
    }

    public static function restore(Document $document): bool
    {
        if (! $document->canRestore()) {
            return false;
        }

        // A page whose first page is gone comes back as a paper of its own.
        $first = $document->page_of_id ? Document::query()->withoutGlobalScope('business')->active()->whereKey($document->page_of_id)->value('id') : null;
        $document->forceFill(['status' => Document::ACTIVE, 'archived_at' => null, 'archived_by' => null, 'page_of_id' => $first])->save();
        Audit::record('core.document.document.restored', $document, summary: __('documents.restored', ['title' => self::logged($document)]),
            changes: ['status' => [Document::ARCHIVED, Document::ACTIVE]]);
        Renewals::newOneBack($document);

        return true;
    }

    /** How many further pages these papers have. @param  list<string>  $ids @return array<string, int> */
    public static function pageCounts(array $ids): array
    {
        return $ids === [] ? [] : array_map('intval', Document::query()->active()->whereIn('page_of_id', $ids)
            ->selectRaw('page_of_id, count(*) as n')->groupBy('page_of_id')->pluck('n', 'page_of_id')->all());
    }

    /** Delete the stored file of a row (the row itself is left to the caller). */
    public static function removeFile(Document $document): void
    {
        if ($document->file_path && ! $document->isPurged()) {
            self::disk()->delete($document->file_path);
        }
    }

    /**
     * Delete the files of documents archived longer than restore_days; the
     * rows stay with purged_at set (FR-M34.01-07). For the retention job
     * (M26.06) or a scheduled command; returns how many files went.
     */
    public static function purge(?\Carbon\CarbonInterface $before = null): int
    {
        $before ??= now()->subDays((int) config('hisabdali.documents.restore_days'));
        $count = 0;

        \App\Support\Privacy\Retention::free(Document::query()->withoutGlobalScope('business'), 'documents', 'business_id')
            ->where('status', Document::ARCHIVED)->whereNull('purged_at')->where('archived_at', '<', $before)
            ->orderBy('archived_at')
            ->chunkById(200, function ($documents) use (&$count) {
                foreach ($documents as $document) {
                    self::removeFile($document);
                    $document->forceFill(['purged_at' => now()])->save();
                    Audit::record('core.document.attachment.deleted', $document, summary: __('documents.audit.purged', ['title' => self::logged($document)]),
                        business: (string) $document->business_id, actorType: 'system');
                    $count++;
                }
            });

        return $count;
    }
}
