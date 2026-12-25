<?php

namespace App\Modules\MyPapers\Support;

use App\Models\Business;
use App\Models\Document;
use App\Modules\Documents\Support\DocumentSettings;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Documents\Support\DocumentTypes;
use App\Modules\Documents\Support\ExpiryMath;
use App\Modules\MyPapers\Models\MyPaper;
use App\Modules\Properties\Support\Houses;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M56.02 The only writer of my_papers. A picture is drawn again as a smaller
 * JPEG (where it was taken is gone), a PDF stays as it is; both go to M34's
 * DocumentStore as sealed files of owner type my_paper, without a last day
 * there, so M34 never reminds a second time: PaperNews does it from here.
 * M34's own pages, the phone and the exports leave these files out. The
 * change log never holds whose paper it is or a number. Added by hand (batch
 * 34).
 */
final class Papers
{
    private const DEFAULTS = ['most' => 200, 'pictures' => 4, 'photo_kb' => 8192, 'photo_side' => 1800, 'mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'], 'soon_days' => 90, 'job_time' => '08:30', 'late_days' => 30,
        // Days before the last day by kind; a kind that is not here takes the days of its type in M34.
        'remind' => ['passport' => [90, 30, 7]]];

    public static function get(string $key): mixed
    {
        return config('hisabdali.my_papers.'.$key, self::DEFAULTS[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** What is over first, then the soonest, without an end last. @return Collection<int, object{row: MyPaper, whose: ?string, words: ?string, left: ?int, state: string}> */
    public static function all(Business $business): Collection
    {
        return self::query($business)->orderByRaw('expires_on asc nulls last')->orderBy('created_at')->get()->map(fn (MyPaper $p) => self::seen($p))->values();
    }

    /** One paper as the pages show it; state: over, soon, later or none. */
    public static function seen(MyPaper $row): object
    {
        $c = $row->content();
        $left = $row->expires_on === null ? null : ExpiryMath::daysLeft(self::today(), $row->expires_on->toDateString());

        return (object) ['row' => $row, 'whose' => $c['whose'], 'words' => $c['words'], 'left' => $left,
            'state' => match (true) {
                $left === null => 'none',
                $left < 0 => 'over',
                $left <= max((int) self::get('soon_days'), ...[0, ...self::days($row)]) => 'soon',
                default => 'later',
            }];
    }

    /** "পাসপোর্ট, রহিম". */
    public static function title(object $p): string
    {
        return $p->row->kindLabel().(filled($p->whose) ? ', '.$p->whose : '');
    }

    /** Days before the last day when a notice goes. @return list<int> */
    public static function days(MyPaper $paper): array
    {
        return ExpiryMath::parseDays((string) $paper->remind_days) ?: self::daysOfKind((string) $paper->kind);
    }

    /** @return list<int> */
    public static function daysOfKind(string $kind): array
    {
        $own = (array) (((array) self::get('remind'))[$kind] ?? []);
        $type = MyPaper::TYPES[$kind] ?? 'other';

        return ExpiryMath::clean($own ?: (DocumentTypes::remindDays($type) ?: (array) DocumentSettings::get('remind_days')));
    }

    public static function find(Business $business, ?string $id): ?MyPaper
    {
        return $id !== null && Str::isUuid($id) ? self::query($business)->find($id) : null;
    }

    /**
     * @param  array<string, mixed>  $data  kind, whose, expires_on, remind_days, number (empty = as it is), remove_number, words, form_key
     * @param  list<UploadedFile>  $pictures
     * @param  list<string>  $drop  ids of pictures to take away
     *
     * @throws PaperException too_many, pictures, photo, room
     */
    public static function save(Business $business, ?MyPaper $paper, array $data, array $pictures, array $drop, string $userId): MyPaper
    {
        return self::withFiles($business, $pictures, function (array $files) use ($business, $paper, $data, $drop, $userId) {
            self::lock($business);
            $key = Str::isUuid($data['form_key'] ?? null) ? strtolower((string) $data['form_key']) : null;

            if ($paper === null) {
                // The same form sent twice is one paper.
                if ($key !== null && ($there = self::query($business)->where('form_key', $key)->first()) !== null) {
                    return $there;
                }
                $most = (int) self::get('most');
                self::query($business)->count() < $most || throw new PaperException('too_many', ['n' => Display::number($most)]);
                $row = (new MyPaper)->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId, 'form_key' => $key]);
            } else {
                $row = self::fresh($paper);
            }

            $given = Houses::clean($data);
            $row->forceFill(['kind' => $given['kind'], 'expires_on' => $given['expires_on'] ?? null, 'remind_days' => $given['remind_days'] ?? null]);
            $packed = Houses::pack(array_intersect_key($given, array_flip(MyPaper::HIDDEN)));
            // The same words in a new envelope are no change.
            $packed === $row->data || $row->data = $packed;
            $fields = [];

            if (filled($given['number'] ?? null) || ($given['remove_number'] ?? false)) {
                $row->number = filled($given['number'] ?? null) ? (string) $given['number'] : null;
                $fields[] = 'number';
            }

            $row->isDirty('expires_on') && $row->forceFill(['told_for' => null, 'told_step' => null, 'watch' => true]);
            $new = ! $row->exists;
            $fields = array_values(array_unique([...$fields, ...array_values(array_diff(array_keys($row->getDirty()), ['data_enc', 'number_enc', 'number_last4', 'told_for', 'told_step', 'business_id', 'created_by', 'form_key', 'id'])), ...($row->isDirty('data_enc') ? ['words'] : [])]));
            $row->save();
            $gone = $drop === [] ? 0 : self::purge($row->pictures()->whereKey(array_values(array_filter($drop, Str::isUuid(...))))->get());
            self::attach($business, $row, $files);

            if ($new || $fields !== [] || $files !== [] || $gone > 0) {
                self::log($new ? 'created' : 'updated', $row, ['fields' => $fields, 'pictures' => count($files), 'removed' => $gone]);
            }

            return $row;
        });
    }

    /**
     * A new last day after the paper was renewed; the old pictures stay beside the new ones as "before", or go for good.
     *
     * @param  list<UploadedFile>  $pictures
     *
     * @throws PaperException not_later, pictures, photo, room
     */
    public static function renew(MyPaper $paper, ?string $until, array $pictures, bool $keepOld, ?string $number = null): MyPaper
    {
        $business = Business::query()->findOrFail($paper->business_id);

        return self::withFiles($business, $pictures, function (array $files) use ($business, $paper, $until, $keepOld, $number) {
            self::lock($business);
            $row = self::fresh($paper);
            $until === null || $row->expires_on === null || $until > $row->expires_on->toDateString() || throw new PaperException('not_later', ['day' => Display::date($row->expires_on)], 'expires_on');

            // Without a new picture the old one is still the only one there is.
            if ($files !== []) {
                $keepOld ? $row->pictures()->update(['renewed_at' => now()]) : self::purge($row->pictures()->get());
            }

            $row->forceFill(['expires_on' => $until, 'told_for' => null, 'told_step' => null, 'watch' => true]);
            filled($number) && $row->number = $number;
            $row->save();
            self::attach($business, $row, $files);
            self::log('renewed', $row, ['pictures' => count($files), 'old_kept' => $keepOld]);

            return $row;
        });
    }

    /** Remind of it or not; for a paper that is over and will not be renewed. */
    public static function watch(MyPaper $paper, bool $on): void
    {
        DB::transaction(function () use ($paper, $on) {
            $row = self::fresh($paper);
            $row->forceFill(['watch' => $on])->save();
            self::log($on ? 'watched' : 'unwatched', $row);
        });
    }

    /** One picture from before a renewal, or one that counts now, for good. */
    public static function dropPicture(MyPaper $paper, Document $picture): void
    {
        DB::transaction(function () use ($paper, $picture) {
            self::purge(collect([$picture]));
            self::log('updated', $paper, ['removed' => 1]);
        });
    }

    /** The paper, its number and its pictures, for good. */
    public static function remove(MyPaper $paper): void
    {
        DB::transaction(function () use ($paper) {
            $row = self::fresh($paper);
            self::purge(self::files([(string) $row->getKey()])->get());
            self::log('removed', $row);
            $row->delete();
        });
    }

    /** A picture that belongs to this paper, or null. */
    public static function picture(MyPaper $paper, string $id): ?Document
    {
        return Str::isUuid($id) ? self::files([(string) $paper->getKey()])->where('status', Document::ACTIVE)->whereNull('purged_at')->find($id) : null;
    }

    /** The caller has checked who asks; every look is written down. */
    public static function show(MyPaper $paper, Document $picture): Response
    {
        abort_unless(filled($picture->file_path) && DocumentStore::disk()->exists($picture->file_path), 404);
        self::log('seen', $paper, ['what' => 'picture']);
        $pdf = $picture->isPdf();

        return response((string) DocumentStore::read($picture), 200, [
            'Content-Type' => $pdf ? 'application/pdf' : 'image/jpeg', 'Content-Disposition' => 'inline; filename="paper.'.($pdf ? 'pdf' : 'jpg').'"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /** A look at the whole number. */
    public static function numberSeen(MyPaper $paper): void
    {
        self::log('seen', $paper, ['what' => 'number']);
    }

    /** M01.08: the owner's account is deleted and the business closed with it: papers, numbers and pictures go. */
    public static function forget(string $userId): void
    {
        $ids = DB::table('my_papers')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->pluck('id')->all();

        foreach (array_chunk($ids, 200) as $some) {
            self::purge(self::files($some)->get());
            DB::table('my_papers')->whereIn('id', $some)->delete();
        }
    }

    // ------------------------------------------------------------------ inside

    /**
     * Pictures are drawn before the step and stored inside it; when the step fails, no file is left behind.
     *
     * @param  list<UploadedFile>  $pictures
     * @param  \Closure(list<UploadedFile>): MyPaper  $do
     */
    private static function withFiles(Business $business, array $pictures, \Closure $do): MyPaper
    {
        $made = [];
        $files = [];

        try {
            foreach (array_values($pictures) as $file) {
                if ($file->getMimeType() === 'application/pdf') {
                    $files[] = $file;

                    continue;
                }
                $small = SellerStores::redraw((string) file_get_contents($file->getRealPath()), (int) self::get('photo_side'));
                $small !== null || throw new PaperException('photo', [], 'pictures');
                $made[] = $path = (string) tempnam(sys_get_temp_dir(), 'paper');
                file_put_contents($path, $small);
                $files[] = new UploadedFile($path, 'paper.jpg', 'image/jpeg', null, true);
            }

            DocumentStore::wouldOverflow($business, array_sum(array_map(fn (UploadedFile $f) => (int) $f->getSize(), $files))) && throw new PaperException('room', [], 'pictures');

            return DB::transaction(fn () => $do($files));
        } finally {
            array_map(fn (string $p) => @unlink($p), $made);
        }
    }

    /** @param list<UploadedFile> $files @throws PaperException pictures */
    private static function attach(Business $business, MyPaper $row, array $files): void
    {
        if ($files === []) {
            return;
        }

        $most = (int) self::get('pictures');
        $row->pictures()->count() + count($files) <= $most || throw new PaperException('pictures', ['n' => Display::number($most)], 'pictures');
        $stored = [];

        try {
            foreach ($files as $file) {
                $stored[] = DocumentStore::store($file, $row, ['kind' => MyPaper::TYPES[$row->kind] ?? 'other'], $business);
            }
        } catch (\Throwable $e) {
            DocumentStore::disk()->delete(array_map(fn (Document $d) => $d->file_path, $stored));

            throw $e;
        }
    }

    /** The files go when the step stands; what is left of a row says only that there was one. @param Collection<int, Document> $papers */
    private static function purge(Collection $papers): int
    {
        $paths = $papers->pluck('file_path')->filter()->values()->all();

        foreach ($papers as $paper) {
            $paper->forceFill(['status' => Document::ARCHIVED, 'archived_at' => $paper->archived_at ?? now(), 'sha256' => null, 'purged_at' => now()])->save();
        }

        $paths === [] || DB::afterCommit(fn () => DocumentStore::disk()->delete($paths));

        return $papers->count();
    }

    /** @param list<string> $ids */
    private static function files(array $ids): Builder
    {
        return Document::query()->withoutGlobalScope('business')->where('documentable_type', 'my_paper')->whereIn('documentable_id', $ids);
    }

    private static function fresh(MyPaper $paper): MyPaper
    {
        return MyPaper::query()->withoutGlobalScope('business')->whereKey($paper->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function lock(Business $business): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['my.papers:'.$business->getKey()]);
    }

    private static function query(Business $business): Builder
    {
        return MyPaper::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, MyPaper $row, array $meta = []): void
    {
        Audit::record('home.assistant.paper.'.$what, $row, summary: __('my_papers.audit.'.$what, [], 'bn'), meta: $meta, business: (string) $row->business_id);
    }
}
