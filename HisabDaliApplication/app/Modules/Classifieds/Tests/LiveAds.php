<?php

namespace App\Modules\Classifieds\Tests;

use App\Models\User;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Models\AdPhoto;

/** Ads that are on show, put there without the form and the admin: short ways for the tests of lists and pages. Added by hand (batch 20). */
trait LiveAds
{
    private int $liveAds = 0;

    /** @param array<string, mixed> $over columns of ads; "photos" = how many pictures (rows only, no files) */
    private function liveAd(string $title, string $category = 'fridges', array $over = [], ?User $by = null): Ad
    {
        $n = str_pad((string) (++$this->liveAds + 900000), 6, '0', STR_PAD_LEFT);
        $photos = $over['photos'] ?? 1;
        unset($over['photos']);
        $user = $by ?? User::factory()->create(['name' => 'বিক্রেতা '.$n, 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $ad = new Ad;
        $ad->forceFill($over + [
            'number' => 'AD-26-'.$n, 'slug' => 'ad-26-'.$n, 'user_id' => $user->getKey(), 'ad_category_id' => AdCategory::query()->where('key', $category)->value('id'), 'state' => Ad::LIVE, 'title' => $title,
            'description' => 'ভালো আছে, দেখে নেবেন।', 'price_paisa' => 1800000, 'district' => 'dhaka', 'upazila' => 'সাভার', 'area' => 'ব্যাংক কলোনি', 'contact_name' => $user->name, 'contact_mobile' => $user->mobile,
            'submitted_at' => now(), 'counted_at' => now(), 'counted_group' => 'other', 'live_at' => now(), 'listed_at' => now(), 'expires_at' => now()->addDays(60), 'touched_at' => now(),
        ])->save();

        for ($i = 1; $i <= $photos; $i++) {
            (new AdPhoto)->forceFill(['ad_id' => $ad->getKey(), 'sort' => $i, 'path' => 'platform/ads/x'.$n.$i.'.jpg', 'thumb_path' => 'platform/ads/x'.$n.$i.'-s.jpg', 'width' => 1200, 'height' => 900,
                'file_hash' => hash('sha256', $n.$i), 'look_hash' => mb_substr(hash('sha256', $n.$i), 0, 16), 'created_at' => now()])->save();
        }

        return $ad->refresh();
    }

    private function noNumber(string $html, Ad $ad): void
    {
        $local = mb_substr((string) $ad->contact_mobile, 3);
        $bangla = strtr($local, array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));

        foreach ([$local, $bangla, mb_substr($local, 1), 'wa.me/88', 'tel:'] as $trace) {
            $this->assertStringNotContainsString($trace, $html);
        }
    }
}
