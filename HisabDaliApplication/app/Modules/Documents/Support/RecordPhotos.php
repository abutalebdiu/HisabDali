<?php

namespace App\Modules\Documents\Support;

use App\Models\Account;
use App\Models\Activity;
use App\Models\Business;
use App\Models\Document;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Classifieds\Support\AdPicture;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Money;
use App\Modules\Operations\Support\Operations;
use App\Modules\Operations\Support\OwnEdit;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\RecurringBills\Support\Bills;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Photos that hang on an entry: field work (M41.02), the bill of a
 * recurring bill (M13.13), receipts of an expense or of a settlement of a
 * staff advance (M13.17). Added by hand (batch 50).
 *
 *     [$voucher, $left] = RecordPhotos::during($business, $files, fn () => Bills::pay(...), fn () => $run);
 *     RecordPhotos::add($record, $files);            // later, from the page of the record
 *     RecordPhotos::remove($document, 'ভুল রসিদ');
 *     RecordPhotos::of($record);                     // to show; ofMany() and counts() for lists
 *
 *  - They are rows of documents (M34.01): one storage, one quota, the same
 *    copy of the data, and the same job that deletes thrown away files.
 *  - A picture is drawn again (upright, smaller, nothing hidden in the
 *    file); a PDF only where a bill may be one.
 *  - Who may see the record sees its photos, and nobody else: they are not
 *    in the list of papers, in reminders or on the phone. The file comes
 *    only through RecordPhotoController, which asks canView().
 *  - A full storage never stops the entry itself (FR-M34.01-09).
 *  - On the vouchers of a recurring bill the photos of the bill are shown.
 */
final class RecordPhotos
{
    public const VOUCHER = 'voucher';

    public const ACTIVITY = 'activity';

    public const BILL_RUN = 'bill_run';

    public const TYPES = [self::VOUCHER, self::ACTIVITY, self::BILL_RUN];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.documents.record_photos.'.$key, $default);
    }

    /** How many a record of this type takes; receipts of single lines are not counted. */
    public static function most(string $type): int
    {
        return (int) self::get('most.'.$type, 5);
    }

    public static function takesPdf(string $type): bool
    {
        return in_array($type, (array) self::get('pdf', []), true);
    }

    // ------------------------------------------------------------- the record

    /** The record of the open business, or null when it takes no photos. */
    public static function record(string $type, string $id): ?Model
    {
        if (! in_array($type, self::TYPES, true) || ! Str::isUuid($id)) {
            return null;
        }

        return self::covered(Document::findOwner($type, strtolower($id), CurrentBusiness::id()));
    }

    /** On which record the photos of this voucher hang: its recurring bill, itself, or none. */
    public static function ofVoucher(Voucher $voucher): ?Model
    {
        $run = $voucher->metaValue('recurring_bill_run_id');

        return ($run !== null ? RecurringBillRun::query()->find($run) : null) ?? self::covered($voucher);
    }

    private static function covered(?Model $record): ?Model
    {
        return match (true) {
            $record instanceof Voucher => self::createKey($record) !== null ? $record : null,
            $record instanceof Activity => in_array($record->activity_type, Activity::OWN_PAGES, true) ? null : $record,
            default => $record,
        };
    }

    /** The key to write a voucher of this type; null for a type without receipts. */
    private static function createKey(Voucher $voucher): ?string
    {
        return self::get('voucher_types.'.$voucher->voucher_type);
    }

    // ---------------------------------------------------------------- who may

    public static function canView(Model $record): bool
    {
        return match (true) {
            $record instanceof Voucher => VoucherAccess::canSee($record),
            $record instanceof Activity => Access::allows('agri.crop_cycle.activity.view'),
            $record instanceof RecurringBillRun => Access::allowsAny(['core.ledger.bill.view', 'home.assistant.bill.view'])
                || Bills::vouchers($record)->contains(fn (Voucher $v) => VoucherAccess::canSee($v)),
            default => false,
        };
    }

    /** Add now: who may write such a record, while it stands. */
    public static function canAdd(Model $record): bool
    {
        return match (true) {
            $record instanceof Voucher => $record->isPosted() && Access::allows((string) self::createKey($record)) && VoucherAccess::canSee($record),
            $record instanceof Activity => ! $record->isCancelled() && OwnEdit::allows('agri.crop_cycle.activity', $record)
                && ($record->operation === null || ! Operations::isClosed($record->operation)),
            $record instanceof RecurringBillRun => $record->status !== RecurringBillRun::SKIPPED && Access::allowsAny(['core.ledger.bill.pay', 'home.assistant.bill.manage']),
            default => false,
        };
    }

    /** A receipt is proof of money: the own one of today, or who may take a voucher back. A photo of field work goes as the entry is edited. */
    public static function canRemove(Document $photo, Model $record): bool
    {
        if (! self::canAdd($record)) {
            return false;
        }

        return $record instanceof Activity || (Access::allows('core.ledger.voucher.reverse') && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse()))
            || ((string) $photo->created_by === (string) auth()->id() && $photo->created_at?->timezone('Asia/Dhaka')->toDateString() === CarbonImmutable::now('Asia/Dhaka')->toDateString());
    }

    public static function needsReason(Model $record): bool
    {
        return ! $record instanceof Activity;
    }

    // ------------------------------------------------------------------- show

    /** @return Collection<int, Document> */
    public static function of(Model $record): Collection
    {
        return self::ofMany((string) Document::ownerTypeOf($record), [(string) $record->getKey()])->get((string) $record->getKey(), collect());
    }

    /** @param list<string> $ids @return Collection<string, Collection<int, Document>> by the id of the record */
    public static function ofMany(string $type, array $ids): Collection
    {
        return $ids === [] ? collect() : Document::query()->active()->where('documentable_type', $type)->whereIn('documentable_id', $ids)
            ->orderBy('created_at')->orderBy('id')->get()->groupBy(fn (Document $d) => (string) $d->documentable_id);
    }

    /** @param list<string> $ids @return array<string, int> */
    public static function counts(string $type, array $ids): array
    {
        return $ids === [] ? [] : array_map('intval', Document::query()->active()->where('documentable_type', $type)->whereIn('documentable_id', $ids)
            ->selectRaw('documentable_id, count(*) as n')->groupBy('documentable_id')->pluck('n', 'documentable_id')->all());
    }

    /** The costs of a settlement in the order they were written, each of which has a place for one receipt. @return Collection<int, VoucherLine> */
    public static function costLines(Model $record): Collection
    {
        if (! $record instanceof Voucher || $record->voucher_type !== 'staff_settlement') {
            return collect();
        }

        return $record->lines()->with('account')->where('line_kind', VoucherLine::ACCOUNT)->where('side', 'debit')
            ->whereNotIn('account_id', Account::query()->withoutGlobalScope('business')->select('id')->where('business_id', $record->business_id)->where('is_payment_account', true))
            ->orderBy('line_no')->get();
    }

    /** "যাতায়াত · ৳২০০.০০" */
    public static function lineLabel(VoucherLine $line): string
    {
        return $line->account?->label().' · '.Money::show((int) $line->amount_paisa);
    }

    // ------------------------------------------------------------- add, remove

    /**
     * Write the entry and its photos as one step: a picture that cannot be read stops it before anything is written, a step that fails
     * leaves no file behind. When the storage is full the entry is written without them.
     *
     * @template T
     *
     * @param  list<array{file: UploadedFile, line?: ?int}>  $files  line: which cost of a settlement, from 0
     * @param  Closure(): T  $do
     * @param  (Closure(T): Model)|null  $on  the record the photos hang on, when it is not what $do gives
     * @return array{0: T, 1: ?string} what $do gave, and words for the person when photos were left out
     *
     * @throws RecordPhotoException
     */
    public static function during(Business $business, array $files, Closure $do, ?Closure $on = null): array
    {
        if ($files === []) {
            return [$do(), null];
        }

        return self::drawn($files, function (array $files) use ($business, $do, $on) {
            return self::cleanly(function (array &$paths) use ($business, $files, $do, $on) {
                $out = $do();

                if (self::overflows($business, $files)) {
                    return [$out, (string) __('record_photos.left_out')];
                }

                $record = $on === null ? $out : $on($out);
                $lines = self::costLines($record)->values();
                $left = self::room($record);
                $dropped = false;

                foreach ($files as $f) {
                    $line = isset($f['line']) ? $lines->get($f['line']) : null;

                    if ($line === null && (self::has($record, $f['file']) || $left-- <= 0)) {
                        $dropped = $dropped || $left < 0;

                        continue;
                    }
                    $paths[] = self::keep($business, $record, $f['file'], $line)->file_path;
                }

                return [$out, $dropped ? (string) __('record_photos.errors.too_many', ['max' => Display::number(self::most((string) Document::ownerTypeOf($record)))]) : null];
            });
        });
    }

    /**
     * More photos on a record that is there already.
     *
     * @param  list<UploadedFile>  $files
     *
     * @throws RecordPhotoException
     */
    public static function add(Model $record, array $files, ?string $lineId = null): int
    {
        $business = Business::query()->findOrFail($record->getAttribute('business_id'));

        return self::drawn(array_map(fn (UploadedFile $f) => ['file' => $f], $files), fn (array $files) => self::cleanly(function (array &$paths) use ($business, $record, $files, $lineId) {
            // Two people at once: one after the other, so the count holds; and it may have been taken back meanwhile.
            $record = $record->newQueryWithoutScopes()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            self::canAdd($record) || throw new RecordPhotoException('closed');
            $line = $lineId === null ? null : self::costLines($record)->firstWhere('id', $lineId);

            if ($lineId !== null) {
                $line !== null || throw new RecordPhotoException('line', [], 'line');
                (count($files) > 1 || self::of($record)->contains('voucher_line_id', $lineId)) && throw new RecordPhotoException('one_a_line');
            } elseif (count($files) > self::room($record)) {
                throw new RecordPhotoException('too_many', ['max' => self::most((string) Document::ownerTypeOf($record))]);
            }

            self::overflows($business, $files) && throw new RecordPhotoException('full');

            foreach ($files as $f) {
                $line === null && self::has($record, $f['file']) && throw new RecordPhotoException('same');
                $paths[] = self::keep($business, $record, $f['file'], $line)->file_path;
            }

            return count($files);
        }));
    }

    /** Out of sight now; the file itself goes after documents.restore_days with the other thrown away papers. */
    public static function remove(Document $photo, ?string $reason = null): void
    {
        DB::transaction(function () use ($photo, $reason) {
            $fresh = Document::query()->withoutGlobalScope('business')->whereKey($photo->getKey())->lockForUpdate()->firstOrFail();
            DocumentStore::archive($fresh, array_filter(['reason' => $reason, 'owner_type' => $fresh->documentable_type, 'owner_id' => (string) $fresh->documentable_id]));
        });
    }

    // ------------------------------------------------------------------ inside

    /** Free places for photos of the whole record. */
    private static function room(Model $record): int
    {
        return max(0, self::most((string) Document::ownerTypeOf($record)) - Document::forOwner($record)->withoutGlobalScope('business')->active()->whereNull('voucher_line_id')->count());
    }

    /** Is this very file on the record already (M25.03)? */
    private static function has(Model $record, UploadedFile $file): bool
    {
        return Document::forOwner($record)->withoutGlobalScope('business')->active()->whereNull('voucher_line_id')->where('sha256', hash_file('sha256', $file->getRealPath()))->exists();
    }

    /**
     * Inside the transaction. One at a time counts and adds, or two people would both take the last free place.
     *
     * @param  list<array{file: UploadedFile}>  $files
     */
    private static function overflows(Business $business, array $files): bool
    {
        BooksLock::take((string) $business->getKey());

        return DocumentStore::wouldOverflow($business, array_sum(array_map(fn (array $f) => (int) $f['file']->getSize(), $files)));
    }

    private static function keep(Business $business, Model $record, UploadedFile $file, ?VoucherLine $line): Document
    {
        $photo = DocumentStore::store($file, $record, ['kind' => $file->getMimeType() === 'application/pdf' ? 'other' : Document::PHOTO], $business);
        $line === null || $photo->forceFill(['voucher_line_id' => $line->getKey()])->save();

        return $photo;
    }

    /**
     * Draw each picture again before anything is written.
     *
     * @param  list<array{file: UploadedFile, line?: ?int}>  $files
     */
    private static function drawn(array $files, Closure $do): mixed
    {
        $made = [];

        try {
            foreach ($files as $i => $f) {
                $path = $f['file']->getRealPath();

                if ($f['file']->getMimeType() === 'application/pdf') {
                    // Its own name may tell more than the person thinks.
                    $files[$i]['file'] = new UploadedFile($path, 'bill.pdf', 'application/pdf', null, true);

                    continue;
                }

                $picture = function_exists('imagecreatefromstring') ? AdPicture::read((string) file_get_contents($path)) : null;
                $picture !== null || throw new RecordPhotoException('not_a_picture', [], isset($f['line']) ? 'lines.'.($f['row'] ?? $f['line']).'.receipt' : 'photos');
                $made[] = $small = (string) tempnam(sys_get_temp_dir(), 'photo');
                file_put_contents($small, $picture->jpeg((int) self::get('side', 1600), false)['bytes']);
                unset($picture);
                $files[$i]['file'] = new UploadedFile($small, 'photo.jpg', 'image/jpeg', null, true);
            }

            return $do($files);
        } finally {
            array_map(fn (string $p) => @unlink($p), $made);
        }
    }

    /** One transaction; when it fails, the files written in it go. @param Closure(array<int, string>&): mixed $do */
    private static function cleanly(Closure $do): mixed
    {
        $paths = [];

        try {
            return DB::transaction(function () use ($do, &$paths) {
                // A step that had to wait too long is done once more: what the first try wrote goes.
                $paths === [] || DocumentStore::disk()->delete($paths);
                $paths = [];

                return $do($paths);
            }, BooksLock::ATTEMPTS);
        } catch (\Throwable $e) {
            $paths === [] || DocumentStore::disk()->delete($paths);

            throw $e;
        }
    }
}
