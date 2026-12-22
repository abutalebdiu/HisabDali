<?php

namespace App\Modules\ShopReviews\Support;

use App\Modules\Sellers\Support\SellerStores;
use App\Modules\ShopReviews\Models\ShopReview;
use App\Modules\ShopReviews\Models\ShopReviewPhoto;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * M20.03 The pictures of a review. Each is drawn again as a small JPEG, so
 * where and with what it was taken is gone; the files are on the private
 * disk and everybody may see them only while the review is shown.
 * Added by hand (batch 17).
 */
final class ReviewPhotos
{
    /** Kinds of picture each photo has: name in the address => column. */
    public const SIZES = ['large' => 'path', 'small' => 'thumb_path'];

    /**
     * Files written before the transaction, so that those of a failed one can be taken away again.
     *
     * @param  list<UploadedFile>  $files
     * @return list<array{path: string, thumb_path: string}>
     *
     * @throws ReviewException photo
     */
    public static function store(array $files): array
    {
        $kept = [];

        foreach ($files as $file) {
            $bytes = (string) file_get_contents($file->getRealPath());
            $row = [];

            foreach (['path' => 'photo_side', 'thumb_path' => 'thumb_side'] as $column => $side) {
                $small = SellerStores::redraw($bytes, (int) ReviewSettings::get($side));
                $path = 'platform/reviews/'.now()->format('Y/m').'/'.Str::uuid7().'.jpg';

                if ($small === null || ! self::disk()->put($path, $small)) {
                    self::remove([...$kept, $row]);
                    throw new ReviewException('photo', [], 'photos');
                }

                $row[$column] = $path;
            }

            $kept[] = $row;
        }

        return $kept;
    }

    /** @param list<array{path: string, thumb_path: string}> $rows */
    public static function attach(ShopReview $review, array $rows): void
    {
        $sort = (int) $review->photos()->max('sort');

        foreach ($rows as $row) {
            (new ShopReviewPhoto)->forceFill($row + ['shop_review_id' => $review->getKey(), 'sort' => ++$sort, 'created_at' => now()])->save();
        }
    }

    /** @param list<array<string, string>> $rows path and thumb_path of each */
    public static function remove(array $rows): void
    {
        $paths = array_merge([], ...array_map(array_values(...), $rows));
        $paths === [] || self::disk()->delete($paths);
    }

    public static function url(ShopReviewPhoto $photo, string $size = 'small'): string
    {
        return route('shop.reviews.photo', [$photo->shop_review_id, $photo->getKey(), $size]);
    }

    /** The picture; of a hidden review only for HisabDali ($hidden). */
    public static function show(ShopReview $review, string $photoId, string $size, bool $hidden = false): Response
    {
        $photo = $review->photos()->whereKey($photoId)->first();
        $path = $photo?->{self::SIZES[$size]};
        abort_if($path === null || ($review->isHidden() && ! $hidden) || ! self::disk()->exists($path), 404);

        return self::disk()->response($path, null, ['Cache-Control' => ($hidden ? 'private' : 'public').', max-age=600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }
}
