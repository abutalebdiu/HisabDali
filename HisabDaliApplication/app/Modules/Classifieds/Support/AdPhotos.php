<?php

namespace App\Modules\Classifieds\Support;

use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdPhoto;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Display;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * M80.03 The pictures of an ad: the only place that writes ad_photos. They
 * lie on the private disk, and show() gives one to the poster, and to others
 * only while the ad is live. A bad file is left out with a word about it; the
 * good ones beside it are kept, so that nobody has to pick them all again.
 *
 * Two fingerprints are kept of each file as it was sent. match() compares
 * them with the pictures of other people's ads that were sent before; what it
 * finds is for the admin to look at and refuses nothing.
 * Added by hand (batch 19).
 */
final class AdPhotos
{
    /**
     * @param  list<UploadedFile>  $files
     * @return list<string> what was wrong with those that were left out, ready to show
     */
    public static function add(Ad $ad, array $files): array
    {
        $problems = [];
        $max = (int) AdSettings::get('max_photos');
        $room = $max - $ad->photos()->count();

        foreach (array_values($files) as $file) {
            $name = mb_substr((string) $file->getClientOriginalName(), 0, 40);

            if ($room <= 0) {
                $problems[] = (string) __('classifieds.photo.too_many', ['max' => Display::number($max)]);

                break;
            }

            if (($why = self::whyNot($file)) !== null) {
                $problems[] = (string) __('classifieds.photo.'.$why, ['name' => $name, 'mb' => Display::number(intdiv((int) AdSettings::get('photo_kb'), 1024))]);

                continue;
            }

            $bytes = (string) file_get_contents($file->getRealPath());
            $picture = AdPicture::read($bytes);

            if ($picture === null) {
                $problems[] = (string) __('classifieds.photo.unreadable', ['name' => $name]);

                continue;
            }

            $kept = self::keep($ad, $picture, hash('sha256', $bytes), $max);
            $kept === null ? $room-- : $problems[] = (string) __('classifieds.photo.'.$kept, ['name' => $name, 'max' => Display::number($max)]);
        }

        return $problems;
    }

    /** @param string $where first, up or down */
    public static function move(Ad $ad, string $photoId, string $where): void
    {
        DB::transaction(function () use ($ad, $photoId, $where) {
            $row = Ads::draft($ad);
            $ids = $row->photos()->pluck('id')->map(strval(...))->all();
            $at = array_search($photoId, $ids, true);

            if ($at === false) {
                return;
            }

            array_splice($ids, $at, 1);
            array_splice($ids, match ($where) {
                'first' => 0, 'up' => max(0, $at - 1), default => $at + 1
            }, 0, [$photoId]);
            self::number($ids);
            Ads::touch($row);
        });
    }

    public static function remove(Ad $ad, string $photoId): void
    {
        DB::transaction(function () use ($ad, $photoId) {
            $row = Ads::draft($ad);
            $photo = $row->photos()->find($photoId);

            if ($photo === null) {
                return;
            }

            self::drop(collect([$photo]));
            self::number($row->photos()->pluck('id')->map(strval(...))->all());
            Ads::touch($row);
        });
    }

    /** Every picture of these ads; the files go when the step is kept. Inside a transaction. @param list<string> $adIds */
    public static function forget(array $adIds): void
    {
        self::drop(AdPhoto::query()->whereIn('ad_id', $adIds)->get());
    }

    /** The picture for somebody on the website: the poster, or anybody while the ad is live. */
    public static function show(string $photoId, string $size, ?string $userId): Response
    {
        $photo = AdPhoto::query()->with('ad')->find($photoId);
        // Everybody sees it (batch 20: also not hidden, held or of somebody shut out).
        $live = $photo?->ad?->isShown() ?? false;
        abort_if($photo?->ad === null || (! $live && ($userId === null || (string) $photo->ad->user_id !== $userId)), 404);

        return self::send($photo, $size, $live);
    }

    /** For an admin: never of a draft. */
    public static function showSent(string $adId, string $photoId, string $size): Response
    {
        $photo = AdPhoto::query()->where('ad_id', $adId)->whereHas('ad', fn ($q) => $q->sent())->find($photoId);
        abort_if($photo === null, 404);

        return self::send($photo, $size, false);
    }

    /** Pictures of this ad that stand in ads other people sent before. Called while the ad is being sent (Ads::send holds the lock). */
    public static function match(Ad $ad): void
    {
        $most = (int) AdSettings::get('look_distance');

        foreach ($ad->photos()->get() as $photo) {
            $distance = $photo->look_hash === null ? '64' : "coalesce(bit_count(('x' || ad_photos.look_hash)::bit(64) # ('x' || ?)::bit(64)), 64)";
            $binds = $photo->look_hash === null ? [] : [$photo->look_hash];
            $found = AdPhoto::query()->join('ads', 'ads.id', '=', 'ad_photos.ad_id')
                ->where('ads.user_id', '!=', $ad->user_id)->whereNotNull('ads.submitted_at')
                ->where(fn ($q) => $q->where('ad_photos.file_hash', $photo->file_hash)->orWhereRaw($distance.' <= ?', [...$binds, $most]))
                ->selectRaw('ad_photos.id, ad_photos.file_hash, '.$distance.' as distance', $binds)
                ->orderBy('ad_photos.created_at')->limit(20)->get();

            foreach ($found as $other) {
                $known = DB::table('ad_photo_matches')->where(fn ($q) => $q->where('ad_photo_id', $photo->getKey())->where('earlier_photo_id', $other->getKey()))
                    ->orWhere(fn ($q) => $q->where('ad_photo_id', $other->getKey())->where('earlier_photo_id', $photo->getKey()))->exists();

                if (! $known) {
                    $exact = $other->file_hash === $photo->file_hash;
                    DB::table('ad_photo_matches')->insert([
                        'id' => (string) Str::uuid7(), 'ad_photo_id' => $photo->getKey(), 'earlier_photo_id' => $other->getKey(),
                        'exact' => $exact, 'distance' => $exact ? 0 : (int) $other->distance, 'created_at' => now(),
                    ]);
                }
            }
        }
    }

    /**
     * Where else the pictures of this ad stand, for the admin.
     *
     * @return Collection<string, list<array{ad: Ad, exact: bool}>> picture id => the other ads
     */
    public static function others(Ad $ad): Collection
    {
        $mine = $ad->photos()->pluck('id')->map(strval(...))->all();
        $pairs = DB::table('ad_photo_matches')->whereIn('ad_photo_id', $mine)->orWhereIn('earlier_photo_id', $mine)->orderBy('created_at')->get();
        $there = fn (object $p) => in_array((string) $p->ad_photo_id, $mine, true) ? [(string) $p->ad_photo_id, (string) $p->earlier_photo_id] : [(string) $p->earlier_photo_id, (string) $p->ad_photo_id];
        // A draft of somebody else is not shown, also when it was sent once.
        $photos = AdPhoto::query()->whereIn('id', $pairs->map(fn ($p) => $there($p)[1]))->whereHas('ad', fn ($q) => $q->sent())->with('ad')->get()->keyBy(fn (AdPhoto $p) => (string) $p->getKey());

        return $pairs->map(fn ($p) => [...$there($p), (bool) $p->exact])->filter(fn (array $p) => $photos->has($p[1]))
            ->groupBy(0)->map(fn (Collection $rows) => $rows->map(fn (array $p) => ['ad' => $photos[$p[1]]->ad, 'exact' => $p[2]])->unique(fn (array $r) => $r['ad']->getKey())->values()->all());
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }

    // -------------------------------------------------------------- inside

    /** The name of a word in classifieds.photo.*, or null when the file may be read. */
    private static function whyNot(UploadedFile $file): ?string
    {
        // Too big for the server itself is said the same way as too big for an ad.
        if (! $file->isValid()) {
            return in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'too_big' : 'unreadable';
        }

        return match (true) {
            $file->getSize() > (int) AdSettings::get('photo_kb') * 1024 => 'too_big',
            // By what is in the file, not by its name.
            ! in_array($file->guessExtension(), (array) AdSettings::get('photo_mimes'), true) => 'kind',
            default => null,
        };
    }

    /** @return string|null why it was not kept after all */
    private static function keep(Ad $ad, AdPicture $picture, string $hash, int $max): ?string
    {
        $stem = 'platform/ads/'.now()->format('Y/m').'/'.Str::uuid7();
        $big = $picture->jpeg((int) AdSettings::get('photo_side'));
        $small = $picture->jpeg((int) AdSettings::get('thumb_side'), mark: false);
        $paths = [$stem.'.jpg', $stem.'-s.jpg'];

        try {
            if (! self::disk()->put($paths[0], $big['bytes']) || ! self::disk()->put($paths[1], $small['bytes'])) {
                self::disk()->delete($paths);

                return 'unreadable';
            }

            $why = DB::transaction(function () use ($ad, $picture, $hash, $max, $big, $paths) {
                $row = Ads::draft($ad);

                if ($row->photos()->count() >= $max) {
                    return 'too_many';
                }

                if ($row->photos()->where('file_hash', $hash)->exists()) {
                    return 'twice';
                }

                (new AdPhoto)->forceFill([
                    'ad_id' => $row->getKey(), 'sort' => (int) $row->photos()->max('sort') + 1, 'path' => $paths[0], 'thumb_path' => $paths[1],
                    'width' => $big['width'], 'height' => $big['height'], 'file_hash' => $hash, 'look_hash' => $picture->look(), 'warnings' => $picture->warnings(), 'created_at' => now(),
                ])->save();
                Ads::touch($row);

                return null;
            });
        } catch (Throwable $e) {
            self::disk()->delete($paths);

            throw $e;
        }

        $why === null || self::disk()->delete($paths);

        return $why;
    }

    private static function send(AdPhoto $photo, string $size, bool $public): Response
    {
        $path = $size === 'small' ? $photo->thumb_path : $photo->path;
        abort_if(! self::disk()->exists($path), 404);

        // Another person at the same phone must not find it in the browser's memory.
        return self::disk()->response($path, 'ad.jpg', ['Content-Type' => 'image/jpeg', 'Cache-Control' => $public ? 'public, max-age=3600' : 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @param Collection<int, AdPhoto> $photos */
    private static function drop(Collection $photos): void
    {
        $paths = $photos->flatMap(fn (AdPhoto $p) => [$p->path, $p->thumb_path])->all();
        AdPhoto::query()->whereIn('id', $photos->pluck('id')->all())->delete();

        if ($paths !== []) {
            DB::afterCommit(fn () => self::disk()->delete($paths));
        }
    }

    /** @param list<string> $ids */
    private static function number(array $ids): void
    {
        foreach ($ids as $i => $id) {
            AdPhoto::query()->whereKey($id)->update(['sort' => $i + 1]);
        }
    }
}
