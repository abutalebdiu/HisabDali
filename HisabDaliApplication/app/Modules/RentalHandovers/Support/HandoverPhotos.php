<?php

namespace App\Modules\RentalHandovers\Support;

use App\Modules\Classifieds\Support\AdPicture;
use App\Modules\RentalHandovers\Models\RentalHandover;
use App\Modules\RentalHandovers\Models\RentalHandoverPhoto;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Rentals\Support\Rentals;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * M39.02 The pictures of a vehicle as it was given and as it came back: the
 * only writer of rental_handover_photos. Each is drawn again by AdPicture,
 * so where and with what it was taken is gone, and lies on the private disk;
 * the pages show it through a route that checks who asks. A bad file is left
 * out with a word about it: the handover itself and the good pictures stay.
 * Added by hand (batch 24).
 */
final class HandoverPhotos
{
    /**
     * @param  list<array{place: string, file: UploadedFile}>  $files
     * @return list<string> what was wrong with those left out, ready to show
     */
    public static function add(RentalHandover $handover, array $files, string $userId): array
    {
        $problems = [];
        $max = (int) HandoverSettings::get('photos_max');

        foreach ($files as ['place' => $place, 'file' => $file]) {
            $name = mb_substr((string) $file->getClientOriginalName(), 0, 40);
            $why = self::whyNot($file) ?? self::keep($handover, $place, $file, $max, $userId);

            if ($why !== null) {
                $problems[] = (string) __('rental_handovers.photo.'.$why, ['name' => $name, 'max' => Display::number($max), 'mb' => Display::number(intdiv((int) HandoverSettings::get('photo_kb'), 1024))]);
            }
            if (in_array($why, ['too_many', 'closed'], true)) {
                break;
            }
        }

        return $problems;
    }

    /** Takes one away, while the bill is not made. @throws HandoverException billed */
    public static function remove(RentalHandoverPhoto $photo): void
    {
        DB::transaction(function () use ($photo) {
            $handover = $photo->handover;

            if (! self::open($handover)) {
                throw new HandoverException('billed');
            }

            $photo->delete();
            DB::afterCommit(fn () => self::disk()->delete([$photo->path, $photo->thumb_path]));
            Audit::record('transport.rental.handover.photo_removed', $handover, summary: __('rental_handovers.audit.photo_removed', ['code' => $handover->rental->operation->code], 'bn'), meta: ['place' => $photo->place], business: (string) $handover->business_id);
        });
    }

    /** The caller has checked who asks. @param string $size big or small */
    public static function show(RentalHandoverPhoto $photo, string $size): Response
    {
        $path = $size === 'small' ? $photo->thumb_path : $photo->path;
        abort_unless(self::disk()->exists($path), 404);

        // Another person at the same phone must not find it in the browser's memory.
        return self::disk()->response($path, 'vehicle.jpg', ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * The nightly job: some months after the end nobody needs them. While
     * money of the booking is still open they stay longer.
     *
     * @return int pictures
     */
    public static function purge(): int
    {
        $before = fn (string $key) => now()->subMonthsNoOverflow(max(1, (int) HandoverSettings::get($key)));
        $gone = 0;

        \App\Support\Privacy\Retention::free(RentalHandoverPhoto::query()->withoutGlobalScope('business'), 'mobile_numbers', 'business_id')->whereHas('handover', fn ($h) => $h->withoutGlobalScope('business')->where('undone_at', '<', $before('photo_months'))->orWhereHas('rental', fn ($r) => $r->withoutGlobalScope('business')
            ->where(fn ($w) => $w->where(fn ($q) => $q->where('state', Rental::COMPLETED)->whereRaw('coalesce(back_at, updated_at) < ?', [$before('photo_months')]))
                ->orWhere(fn ($q) => $q->where('state', Rental::CANCELLED)->where('updated_at', '<', $before('photo_months')))
                ->orWhere(fn ($q) => $q->where('state', Rental::RETURNED)->where('back_at', '<', $before('photo_months_open'))))))
            ->chunkById(200, function (Collection $photos) use (&$gone) {
                self::disk()->delete($photos->flatMap(fn (RentalHandoverPhoto $p) => [$p->path, $p->thumb_path])->all());
                $gone += RentalHandoverPhoto::query()->withoutGlobalScope('business')->whereKey($photos->modelKeys())->delete();
            });

        return $gone;
    }

    /** The account of this owner is deleted and the businesses are closed: the pictures go now. Inside a transaction. */
    public static function forget(string $userId): void
    {
        $photos = RentalHandoverPhoto::query()->withoutGlobalScope('business')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->get();
        RentalHandoverPhoto::query()->withoutGlobalScope('business')->whereKey($photos->modelKeys())->delete();
        $paths = $photos->flatMap(fn (RentalHandoverPhoto $p) => [$p->path, $p->thumb_path])->all();
        $paths === [] || DB::afterCommit(fn () => self::disk()->delete($paths));
    }

    /** Pictures can be added and taken away: the side stands and there is no bill. */
    public static function open(RentalHandover $handover): bool
    {
        return $handover->undone_at === null && $handover->rental->invoice_voucher_id === null && in_array($handover->rental->state, [Rental::ACTIVE, Rental::RETURNED], true);
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }

    // -------------------------------------------------------------- inside

    /** The name of a word in rental_handovers.photo.*, or null when the file may be read. */
    private static function whyNot(UploadedFile $file): ?string
    {
        if (! $file->isValid()) {
            return in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'too_big' : 'unreadable';
        }

        return match (true) {
            $file->getSize() > (int) HandoverSettings::get('photo_kb') * 1024 => 'too_big',
            // By what is in the file, not by its name.
            ! in_array($file->guessExtension(), (array) HandoverSettings::get('photo_mimes'), true) => 'kind',
            default => null,
        };
    }

    /** @return string|null why it was not kept */
    private static function keep(RentalHandover $handover, string $place, UploadedFile $file, int $max, string $userId): ?string
    {
        $picture = AdPicture::read((string) file_get_contents($file->getRealPath()));

        if ($picture === null) {
            return 'unreadable';
        }

        $stem = 'businesses/'.$handover->business_id.'/rental_handovers/'.Str::uuid7();
        $paths = [$stem.'.jpg', $stem.'-s.jpg'];

        try {
            if (! self::disk()->put($paths[0], $picture->jpeg((int) HandoverSettings::get('photo_side'), mark: false)['bytes']) || ! self::disk()->put($paths[1], $picture->jpeg((int) HandoverSettings::get('thumb_side'), mark: false)['bytes'])) {
                self::disk()->delete($paths);

                return 'unreadable';
            }

            $why = DB::transaction(function () use ($handover, $place, $paths, $max, $userId) {
                $rental = Rentals::lock($handover->rental);
                $row = RentalHandover::query()->withoutGlobalScope('business')->findOrFail($handover->getKey())->setRelation('rental', $rental);

                if (! self::open($row)) {
                    return 'closed';
                }
                if ($row->photos()->count() >= $max) {
                    return 'too_many';
                }

                (new RentalHandoverPhoto)->forceFill(['rental_handover_id' => $row->getKey(), 'business_id' => $row->business_id, 'place' => $place, 'sort' => (int) array_search($place, RentalHandoverPhoto::PLACES, true),
                    'path' => $paths[0], 'thumb_path' => $paths[1], 'created_by' => $userId])->save();

                return null;
            });
        } catch (Throwable $e) {
            self::disk()->delete($paths);

            throw $e;
        }

        $why === null || self::disk()->delete($paths);

        return $why;
    }
}
