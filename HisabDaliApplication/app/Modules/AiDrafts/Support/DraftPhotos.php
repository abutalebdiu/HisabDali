<?php

namespace App\Modules\AiDrafts\Support;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\AiDrafts\Models\AiDraftPhoto;
use App\Support\Access\Access;
use App\Support\Security\SensitiveData;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * M36.03 The photos behind an AI draft. Added by hand (batch 11).
 *
 *  - redraw(): the upload drawn again as a JPEG, upright, at most keep_side
 *    pixels long. Drawing it again leaves out everything else in the file
 *    (EXIF: place, time, phone), so only the picture is kept and sent;
 *  - put():    encrypted (SensitiveData) on the private disk, under
 *              businesses/{business}/ai/{uuid}.enc;
 *  - keepWith(): the draft was saved: its photos belong to that voucher;
 *  - mayView(): the person who made the draft, or, once it is an entry,
 *              everyone who may open that entry;
 *  - purge():  nightly, deletes the files of drafts that were discarded or
 *              failed more than unused_keep_days ago; the rows stay.
 * There is no public link.
 */
final class DraftPhotos
{
    /** Voucher type => the key that opens its page. */
    private const VIEW_KEYS = [
        'sale' => 'core.sales.sale.view', 'collection' => 'core.sales.collection.view',
        'purchase' => 'core.purchase.purchase.view', 'supplier_payment' => 'core.purchase.purchase.view',
        'expense' => 'core.ledger.expense.view', 'income' => 'core.ledger.income.view',
    ];

    /** Without GD a photo cannot be shrunk or cleaned, so none is taken. */
    public static function ready(): bool
    {
        return function_exists('imagecreatefromstring') && function_exists('imagejpeg');
    }

    public static function disk(): Filesystem
    {
        return Storage::disk((string) AiDraftSettings::get('photo.disk'));
    }

    /**
     * One upload made ready to keep and to send, or null when it cannot be drawn.
     *
     * @return array{bytes: string, mime: string, width: int, height: int, sha256: string}|null
     */
    public static function prepare(string $path): ?array
    {
        $raw = @file_get_contents($path);

        if ($raw === false || $raw === '') {
            return null;
        }

        $small = self::redraw($raw, self::turn($path), (int) AiDraftSettings::get('photo.keep_side'), (int) AiDraftSettings::get('photo.quality'));

        return $small === null ? null : $small + ['mime' => 'image/jpeg', 'sha256' => hash('sha256', $raw)];
    }

    /** @return array{bytes: string, width: int, height: int}|null */
    public static function redraw(string $raw, int $degrees, int $side, int $quality): ?array
    {
        if (! self::ready() || ($source = @imagecreatefromstring($raw)) === false) {
            return null;
        }

        $w = imagesx($source);
        $h = imagesy($source);
        $scale = min(1, $side / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        // On white, so a see-through PNG does not turn black.
        $target = imagecreatetruecolor($nw, $nh);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);
        unset($source);

        if ($degrees !== 0 && ($turned = imagerotate($target, $degrees, 0)) !== false) {
            $target = $turned;
        }

        ob_start();
        imagejpeg($target, null, $quality);
        $bytes = (string) ob_get_clean();

        return $bytes === '' ? null : ['bytes' => $bytes, 'width' => imagesx($target), 'height' => imagesy($target)];
    }

    /** Degrees to turn left so the photo stands upright (the EXIF orientation of phone photos). */
    public static function turn(string $path): int
    {
        if (! function_exists('exif_read_data')) {
            return 0;
        }

        $exif = @exif_read_data($path);

        return match ((int) (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1)) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };
    }

    /**
     * Keep the pages of a draft. Call inside the transaction that made it; on
     * a rollback the files are left without a row.
     *
     * @param  list<array{bytes: string, mime: string, width: int, height: int, sha256: string}>  $pictures
     */
    public static function put(AiDraft $draft, array $pictures): void
    {
        foreach (array_values($pictures) as $i => $p) {
            $id = (string) Str::uuid7();
            $path = 'businesses/'.$draft->business_id.'/ai/'.$id.'.enc';

            if (! self::disk()->put($path, SensitiveData::encrypt($p['bytes']))) {
                throw new RuntimeException('Draft photo could not be stored.');
            }

            (new AiDraftPhoto)->forceFill([
                'id' => $id,
                'business_id' => $draft->business_id,
                'ai_draft_id' => $draft->getKey(),
                'page' => $i + 1,
                'file_path' => $path,
                'mime' => $p['mime'],
                'size_bytes' => strlen($p['bytes']),
                'width' => $p['width'],
                'height' => $p['height'],
                'sha256' => $p['sha256'],
            ])->save();
        }
    }

    /**
     * The pages of a draft as they were sent, to read the paper again.
     *
     * @return list<array{bytes: string, mime: string, width: int, height: int, sha256: string}>
     */
    public static function pictures(AiDraft $draft): array
    {
        $out = [];

        foreach ($draft->photos()->whereNull('purged_at')->get() as $photo) {
            if (($bytes = self::bytes($photo)) === null) {
                return [];
            }
            $out[] = ['bytes' => $bytes, 'mime' => (string) $photo->mime, 'width' => (int) $photo->width, 'height' => (int) $photo->height, 'sha256' => (string) $photo->sha256];
        }

        return $out;
    }

    public static function keepWith(AiDraft $draft, Voucher $voucher): void
    {
        AiDraftPhoto::everywhere()->where('business_id', $draft->business_id)->where('ai_draft_id', $draft->getKey())
            ->update(['voucher_id' => $voucher->getKey(), 'updated_at' => now()]);
    }

    /** Photos of one entry of the open business, for its own page. @return Collection<int, AiDraftPhoto> */
    public static function ofVoucher(string $voucherId): Collection
    {
        return AiDraftPhoto::query()->where('voucher_id', $voucherId)->whereNull('purged_at')->orderBy('page')->get();
    }

    public static function mayView(AiDraftPhoto $photo, User $user): bool
    {
        if ((string) $photo->draft?->user_id === (string) $user->getKey() && Access::allows(AiDraftKeys::ENTRY_CREATE)) {
            return true;
        }

        $key = self::VIEW_KEYS[(string) $photo->voucher?->voucher_type] ?? null;

        return $key !== null && Access::allows($key);
    }

    public static function response(AiDraftPhoto $photo): Response
    {
        $bytes = $photo->purged_at === null ? self::bytes($photo) : null;
        abort_if($bytes === null, 404);

        return response($bytes, 200, [
            'Content-Type' => $photo->mime,
            'Content-Disposition' => 'inline; filename="photo-'.$photo->page.'.jpg"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /** Files of drafts nobody saved are deleted. Returns how many. */
    public static function purge(): int
    {
        $before = now()->subDays((int) AiDraftSettings::get('photo.unused_keep_days'));
        $count = 0;

        \App\Support\Privacy\Retention::free(AiDraftPhoto::everywhere(), 'documents', 'business_id')->whereNull('purged_at')->whereNull('voucher_id')
            ->whereIn('ai_draft_id', AiDraft::everywhere()->whereIn('status', [AiDraft::DISCARDED, AiDraft::FAILED])
                ->whereRaw('coalesce(discarded_at, created_at) < ?', [$before])->select('id'))
            ->chunkById(200, function ($photos) use (&$count) {
                foreach ($photos as $photo) {
                    self::disk()->delete($photo->file_path);
                    $photo->forceFill(['purged_at' => now()])->save();
                    $count++;
                }
            });

        return $count;
    }

    private static function bytes(AiDraftPhoto $photo): ?string
    {
        if (! self::disk()->exists($photo->file_path)) {
            return null;
        }

        return SensitiveData::decrypt((string) self::disk()->get($photo->file_path));
    }
}
