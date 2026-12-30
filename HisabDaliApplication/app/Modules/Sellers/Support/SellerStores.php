<?php

namespace App\Modules\Sellers\Support;

use App\Models\Business;
use App\Modules\Classifieds\Support\AdPicture;
use App\Modules\Sellers\Models\SellerStore;
use App\Modules\Storefront\Support\KnownUnion;
use App\Support\Audit\Audit;
use App\Support\Site\UnionPick;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * M15.03 The seller's store page: saving it, its images and whether
 * visitors may see it. Added by hand (batch 10).
 *
 * A page is public only while the owner has it switched on AND the seller
 * is verified (Sellers::canPublish), checked on every visit, so a
 * suspended seller's page and images are gone at once. Images are drawn
 * again before they are kept, which also drops the place and phone data a
 * photo carries.
 */
final class SellerStores
{
    public const IMAGES = ['logo', 'cover'];

    public static function for(Business $business): ?SellerStore
    {
        return SellerStore::query()->where('business_id', $business->getKey())->first();
    }

    /** Starting values from the business profile, not saved yet. */
    public static function blank(Business $business): SellerStore
    {
        $store = new SellerStore([
            'name' => mb_substr((string) $business->name, 0, 80),
            'slug' => self::suggestSlug($business),
            'district' => $business->district,
            'upazila' => $business->upazila,
            // Known already from the plots or the owner's profile (batch 50, M03.10); on the page only once it is saved.
            'union_name' => KnownUnion::ofBusiness($business, $business->district, $business->upazila),
            'address_line' => mb_substr((string) $business->address, 0, 200) ?: null,
            'open_days' => SellerStore::DAYS,
            'opens_at' => '09:00',
            'closes_at' => '21:00',
        ]);
        $store->forceFill(['business_id' => $business->getKey()]);

        return $store;
    }

    /** The store a visitor may see at this address, or null. */
    public static function visible(string $slug): ?SellerStore
    {
        $store = SellerStore::query()->with('business')->where('slug', $slug)->where('is_published', true)->first();

        return $store !== null && $store->business !== null && Sellers::canPublish($store->business) ? $store : null;
    }

    /**
     * @param  array<string, mixed>  $data  validated fields, with is_published
     * @param  array<string, UploadedFile>  $images  logo, cover
     * @param  list<string>  $remove  images to take off
     */
    public static function save(Business $business, array $data, array $images, array $remove): SellerStore
    {
        $publish = (bool) $data['is_published'];

        if ($publish && ($why = Sellers::whyNotPublish($business)) !== null) {
            throw new SellerException('store_'.$why, field: 'is_published');
        }

        return DB::transaction(function () use ($business, $data, $images, $remove, $publish) {
            $store = SellerStore::query()->where('business_id', $business->getKey())->lockForUpdate()->first();
            $new = $store === null;
            if ($new) {
                $store = self::blank($business);
                // What was only offered is kept when the form says it.
                $store->union_name = null;
            }
            $wasPublic = $store->is_published;

            $store->fill($data);
            // A union of another upazila is one that was not picked again.
            $store->union_name = UnionPick::read($store->district, $store->upazila, $store->union_name);
            // A number that is not shown is not kept here.
            $store->phone = $store->show_phone ? ($data['phone'] ?? null) : null;

            $old = [];
            foreach (self::IMAGES as $image) {
                $column = $image.'_path';
                if (isset($images[$image])) {
                    $old[] = $store->{$column};
                    $store->{$column} = self::keepImage($business, $image, $images[$image]);
                } elseif (in_array($image, $remove, true)) {
                    $old[] = $store->{$column};
                    $store->{$column} = null;
                }
            }

            $store->forceFill([
                'is_published' => $publish,
                'published_at' => $publish ? ($store->published_at ?? now()) : $store->published_at,
            ])->save();

            Audit::record('commerce.seller.store.'.($new ? 'created' : 'updated'), $store,
                summary: __('seller_store.audit.'.match (true) {
                    $publish && ! $wasPublic => 'published',
                    ! $publish && $wasPublic => 'hidden',
                    default => 'saved',
                }, ['name' => $store->name], 'bn'),
                changes: $new ? [] : Audit::diff($store), business: $business);

            DB::afterCommit(fn () => self::disk()->delete(array_values(array_filter($old))));

            return $store;
        });
    }

    public static function disk(): Filesystem
    {
        return Storage::disk((string) SellerSettings::get('paper_disk'));
    }

    /** "রহিম ট্রেডার্স" has no Latin letters, so it starts as "store-" and a few characters of its own id. */
    public static function suggestSlug(Business $business): string
    {
        $slug = Str::limit(Str::slug((string) $business->name), 50, '');

        if (! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) || strlen($slug) < 3 || in_array($slug, (array) SellerSettings::get('reserved_slugs'), true)) {
            $slug = 'store-'.substr(str_replace('-', '', (string) $business->getKey()), -6);
        }

        return SellerStore::query()->where('slug', $slug)->where('business_id', '!=', $business->getKey())->exists()
            ? $slug.'-'.substr(str_replace('-', '', (string) $business->getKey()), -4)
            : $slug;
    }

    /** Shrinks the picture and keeps it as JPEG (or as it came, when the server has no GD). Returns its path. */
    private static function keepImage(Business $business, string $image, UploadedFile $file): string
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $small = self::redraw($bytes, (int) SellerSettings::get($image.'_side'));
        $ext = $small !== null ? 'jpg' : match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
        $path = 'businesses/'.$business->getKey().'/store/'.Str::uuid7().'.'.$ext;

        if (! self::disk()->put($path, $small ?? $bytes)) {
            throw new RuntimeException('Store image could not be stored.');
        }

        return $path;
    }

    /** The picture as a JPEG at most $side pixels long, on white; null when it cannot be drawn. */
    public static function redraw(string $bytes, int $side): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return null;
        }

        // Drawing it again loses the mark that says how the phone was held, so the picture is turned first.
        $source = AdPicture::turned($source, $bytes);
        $w = imagesx($source);
        $h = imagesy($source);
        $scale = min(1, $side / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $target = imagecreatetruecolor($nw, $nh);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagejpeg($target, null, 85);
        $out = (string) ob_get_clean();

        return $out === '' ? null : $out;
    }
}
