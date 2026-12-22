<?php

namespace App\Modules\Storefront\Support;

use App\Modules\Listings\Support\PublicListings;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\Storefront\Models\ShopBanner;
use App\Support\Audit\Audit;
use App\Support\Site\SampleCatalog;
use App\Support\Site\ShopCatalog;
use App\Support\Site\ShopCategories;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * M16.01 The banners of the shop's front page: saving them with their
 * picture, which ones run today and where a click goes. Every save leaves an
 * audit row. Added by hand (batch 12).
 */
final class Banners
{
    /** Page of the banner form => route of the website. Nothing else can be linked, so a banner never leads outside. */
    public const PAGES = [
        'products' => 'shop.products', 'sell' => 'site.sell', 'ads' => 'ads.index', 'services' => 'services.index',
        'track' => 'shop.order_status', 'pricing' => 'site.pricing', 'help' => 'site.help',
    ];

    /** @param  array<string, mixed>  $data  validated fields of the row */
    public static function save(?ShopBanner $banner, array $data, ?UploadedFile $picture, bool $removePicture = false): ShopBanner
    {
        $path = null;

        try {
            return DB::transaction(function () use ($banner, $data, $picture, $removePicture, &$path) {
                $new = $banner === null;
                $banner ??= new ShopBanner;

                // The fields the chosen kind of link does not use are emptied, so an old value never lingers.
                $data['category_id'] = $data['link_type'] === 'category' ? ($data['category_id'] ?? null) : null;
                $data['product_slug'] = $data['link_type'] === 'product' ? ($data['product_slug'] ?? null) : null;
                $data['page'] = $data['link_type'] === 'page' ? ($data['page'] ?? null) : null;
                $banner->fill($data);

                $old = $banner->picture_path;
                if ($picture !== null) {
                    $banner->picture_path = $path = self::keep($picture);
                } elseif ($removePicture) {
                    $banner->picture_path = null;
                }
                $banner->save();

                Audit::record('admin.shop_front.banner_'.($new ? 'created' : 'updated'), $banner,
                    summary: __('shop_banners.audit.saved', ['title' => $banner->title_bn], 'bn'),
                    changes: $new ? [] : Audit::diff($banner), business: false);

                if ($old !== null && $old !== $banner->picture_path) {
                    DB::afterCommit(fn () => self::disk()->delete($old));
                }

                return $banner;
            });
        } catch (Throwable $e) {
            // Nothing was saved, so the new picture has no owner.
            if ($path !== null) {
                self::disk()->delete($path);
            }

            throw $e;
        }
    }

    public static function delete(ShopBanner $banner): void
    {
        DB::transaction(function () use ($banner) {
            Audit::record('admin.shop_front.banner_deleted', $banner,
                summary: __('shop_banners.audit.deleted', ['title' => $banner->title_bn], 'bn'), business: false);
            $path = $banner->picture_path;
            $banner->delete();

            if ($path !== null) {
                DB::afterCommit(fn () => self::disk()->delete($path));
            }
        });
    }

    /** The banners visitors see now, in the admin's order. @return Collection<int, ShopBanner> */
    public static function running(): Collection
    {
        try {
            return ShopBanner::query()->running()->with('category')
                ->limit((int) StorefrontSettings::get('home_banners'))->get();
        } catch (Throwable) {
            // No database yet: the page opens without banners.
            return collect();
        }
    }

    /** Where a click goes, or null for a banner that is only looked at (or whose target is gone). */
    public static function link(ShopBanner $banner): ?string
    {
        return match ($banner->link_type) {
            'category' => $banner->category !== null && ShopCategories::find($slug = ShopCategories::slug($banner->category)) !== null
                ? route('shop.products', ['category' => $slug]) : null,
            'product' => $banner->product_slug !== null && ShopCatalog::find($banner->product_slug) !== null
                ? route('shop.show', $banner->product_slug) : null,
            'page' => isset(self::PAGES[$banner->page]) ? route(self::PAGES[$banner->page]) : null,
            default => null,
        };
    }

    /**
     * The product's own part of what the admin typed: the slug itself, or
     * the address of its page on this website. Null for anything else.
     */
    public static function slugFrom(?string $typed): ?string
    {
        $typed = trim((string) $typed);

        if (str_contains($typed, '/')) {
            $host = parse_url($typed, PHP_URL_HOST);
            if ($host !== null && ! in_array(mb_strtolower((string) $host), [mb_strtolower((string) parse_url(url('/'), PHP_URL_HOST)), mb_strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))], true)) {
                return null;
            }
            $typed = preg_match('~/shop/products/([^/?#]+)/?(?:[?#].*)?$~', $typed, $m) ? $m[1] : '';
        }

        return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $typed) ? $typed : null;
    }

    /** Whether buyers can open a product with this address now. */
    public static function productExists(string $slug): bool
    {
        return PublicListings::find($slug) !== null || (StorefrontSettings::samples() && SampleCatalog::find($slug) !== null);
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }

    /** Shrinks the picture and keeps it as JPEG (or as it came, when the server cannot draw it). Returns its path. */
    private static function keep(UploadedFile $file): string
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $small = SellerStores::redraw($bytes, (int) StorefrontSettings::get('banner_side'));
        $ext = $small !== null ? 'jpg' : match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
        $path = 'platform/banners/'.Str::uuid7().'.'.$ext;

        if (! self::disk()->put($path, $small ?? $bytes)) {
            throw new RuntimeException('Banner picture could not be stored.');
        }

        return $path;
    }

    /** Today in Bangladesh (the app clock is UTC). */
    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
