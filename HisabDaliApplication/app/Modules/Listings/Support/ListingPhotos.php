<?php

namespace App\Modules\Listings\Support;

use App\Models\Business;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingPhoto;
use App\Modules\Sellers\Support\SellerStores;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * M15.11 The photos of a listing: drawn again as a small JPEG (which drops
 * the place and phone data a photo carries) with a smaller one for lists,
 * on the private disk of the store page. The first photo is the main one.
 * Added by hand (batch 12).
 */
final class ListingPhotos
{
    /** Two kinds of picture each photo has: column => setting of its longest side. */
    public const SIZES = ['large' => 'path', 'small' => 'thumb_path'];

    /**
     * Add photos after the ones there; the same file twice is kept once.
     *
     * @param  list<UploadedFile>  $files
     * @return int how many were added
     *
     * @throws ListingException too_many_photos
     */
    public static function add(Business $business, OnlineListing $listing, array $files): int
    {
        if ($files === []) {
            return 0;
        }

        $kept = [];

        try {
            return DB::transaction(function () use ($business, $listing, $files, &$kept) {
                $locked = OnlineListing::query()->withoutGlobalScope('business')->whereKey($listing->getKey())->lockForUpdate()->firstOrFail();
                $have = $locked->photos()->get();
                $max = (int) ListingSettings::get('max_photos');
                $sort = (int) $have->max('sort');
                $seen = $have->pluck('sha256')->filter()->all();
                $added = 0;

                foreach ($files as $file) {
                    $bytes = (string) file_get_contents($file->getRealPath());
                    $sha = hash('sha256', $bytes);

                    if (in_array($sha, $seen, true)) {
                        continue;
                    }

                    if ($have->count() + $added >= $max) {
                        throw new ListingException('too_many_photos', ['max' => \App\Support\Display::number($max)], 'photos');
                    }

                    $row = new OnlineListingPhoto;
                    $paths = [];

                    foreach (['path' => 'photo_side', 'thumb_path' => 'thumb_side'] as $column => $side) {
                        $paths[$column] = $kept[] = self::put($business, $listing, $file, $bytes, (int) ListingSettings::get($side));
                    }

                    $row->forceFill($paths + [
                        'business_id' => $business->getKey(),
                        'online_listing_id' => $listing->getKey(),
                        'bytes' => (int) self::disk()->size($paths['path']),
                        'sha256' => $sha,
                        'sort' => ++$sort,
                    ])->save();
                    $seen[] = $sha;
                    $added++;
                }

                return $added;
            });
        } catch (\Throwable $e) {
            self::disk()->delete($kept);

            throw $e;
        }
    }

    public static function remove(OnlineListing $listing, OnlineListingPhoto $photo): void
    {
        DB::transaction(function () use ($photo) {
            $paths = [$photo->path, $photo->thumb_path];
            $photo->delete();
            DB::afterCommit(fn () => self::disk()->delete($paths));
        });
    }

    /** Put one photo first. */
    public static function makeMain(OnlineListing $listing, OnlineListingPhoto $photo): void
    {
        DB::transaction(function () use ($listing, $photo) {
            $rows = $listing->photos()->lockForUpdate()->get();
            $sort = 1;

            foreach ([$rows->firstWhere('id', $photo->id), ...$rows->where('id', '!=', $photo->id)] as $row) {
                $row?->forceFill(['sort' => $sort++])->save();
            }
        });
    }

    /** Forget the files of a listing that is deleted (call inside the transaction). */
    public static function forgetFiles(OnlineListing $listing): void
    {
        $paths = $listing->photos()->get()->flatMap(fn (OnlineListingPhoto $p) => [$p->path, $p->thumb_path])->all();
        DB::afterCommit(fn () => self::disk()->delete($paths));
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }

    /** Its address for buyers (the page is served only while the listing may be seen). */
    public static function url(OnlineListing $listing, OnlineListingPhoto $photo, string $size = 'small'): string
    {
        return route('shop.listing_photo', [$listing->slug, $photo->id, $size]);
    }

    private static function put(Business $business, OnlineListing $listing, UploadedFile $file, string $bytes, int $side): string
    {
        $small = SellerStores::redraw($bytes, $side);
        $ext = $small !== null ? 'jpg' : match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
        $path = 'businesses/'.$business->getKey().'/listings/'.$listing->getKey().'/'.Str::uuid7().'.'.$ext;

        if (! self::disk()->put($path, $small ?? $bytes)) {
            throw new RuntimeException('Listing photo could not be stored.');
        }

        return $path;
    }
}
