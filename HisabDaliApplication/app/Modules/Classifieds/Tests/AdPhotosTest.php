<?php

namespace App\Modules\Classifieds\Tests;

use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdPhoto;
use App\Modules\Classifieds\Support\AdPhotos;
use App\Modules\Classifieds\Support\AdPicture;
use App\Modules\Classifieds\Support\AdSettings;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M80.03 The pictures of an ad: what is taken, what is gone from them, their order, who sees them, and the same picture in the ad of another. Added by hand (batch 19). */
class AdPhotosTest extends TestCase
{
    use AdTestSetup;

    /** An upright picture (red at the top left) as a camera held another way stores it, with a place in it. */
    private function turned(int $orientation): string
    {
        $image = imagecreatetruecolor(900, 600);
        imagefill($image, 0, 0, imagecolorallocate($image, 0, 0, 255));
        imagefilledrectangle($image, 0, 0, 299, 299, imagecolorallocate($image, 255, 0, 0));
        $image = match ($orientation) {
            3 => imagerotate($image, 180, 0), 6 => imagerotate($image, 90, 0), 8 => imagerotate($image, 270, 0), default => $image
        };
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = (string) ob_get_clean();
        $tiff = "II*\0".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, $orientation, 0).pack('V', 0).'GPS-23.8500,90.2600 secret-camera';
        $exif = "Exif\0\0".$tiff;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }

    public function test_a_picture_is_turned_upright_made_smaller_and_loses_what_was_hidden_in_it(): void
    {
        $ad = $this->begin();

        foreach ([1, 3, 6, 8] as $orientation) {
            $this->write($ad, ['do' => 'upload', 'photos' => [$this->file($this->turned($orientation))]])->assertSessionHasNoErrors();
            $photo = $ad->photos()->get()->last();
            $this->assertSame([900, 600], [$photo->width, $photo->height], 'orientation '.$orientation);
            $kept = (string) AdPhotos::disk()->get($photo->path);
            $this->assertStringNotContainsString('GPS', $kept);
            $this->assertStringNotContainsString('secret-camera', $kept);
            $this->assertStringNotContainsString('Exif', $kept);
            $corner = imagecolorat(imagecreatefromstring($kept), 30, 30);
            $this->assertGreaterThan(200, ($corner >> 16) & 255);
            $this->assertLessThan(60, $corner & 255);
            $ad->photos()->get()->each(fn (AdPhoto $p) => AdPhotos::remove($ad, (string) $p->getKey()));
        }

        $this->write($ad, ['do' => 'upload', 'photos' => [$this->picture(1, 'big.jpg', 3000, 2000)]]);
        $photo = $ad->photos()->sole();
        $this->assertSame([1600, 1067], [$photo->width, $photo->height]);
        [$w, $h] = getimagesizefromstring((string) AdPhotos::disk()->get($photo->thumb_path));
        $this->assertSame([480, 320], [$w, $h]);
        // Off the disk that has addresses.
        $this->assertStringStartsWith('platform/ads/', $photo->path);
    }

    public function test_the_small_mark_is_seen_on_light_and_on_dark(): void
    {
        foreach ([0xFFFFFF, 0x000000] as $colour) {
            $image = imagecreatetruecolor(1200, 900);
            imagefill($image, 0, 0, $colour);
            ob_start();
            imagejpeg($image, null, 95);
            $out = imagecreatefromstring(AdPicture::read((string) ob_get_clean())->jpeg(1200)['bytes']);
            $light = $dark = 0;
            for ($x = 980; $x < 1180; $x += 2) {
                for ($y = 835; $y < 885; $y += 2) {
                    (imagecolorat($out, $x, $y) & 255) > 130 ? $light++ : $dark++;
                }
            }
            $this->assertGreaterThan(150, $light);
            $this->assertGreaterThan(150, $dark);
            $this->assertSame($colour & 255 ? 255 : 0, imagecolorat($out, 100, 100) & 255);
        }
    }

    public function test_bad_files_are_left_out_with_a_word_and_the_good_ones_kept(): void
    {
        AdSettings::fake(['max_photos' => 3]);
        config(['hisabdali.ads.photo_kb' => 200]);
        $ad = $this->begin();
        $big = $this->file($this->scene(9, 200, 200).str_repeat('x', 300 * 1024), 'too-big.jpg');
        $this->write($ad, ['do' => 'upload', 'photos' => [$this->file('%PDF-1.4 no picture', 'paper.pdf'), $this->file('<?php echo 1;', 'trick.jpg'), $big, $this->picture(1), $this->picture(1, 'again.jpg')]])
            ->assertSessionHasErrors('photos');
        $said = implode(' ', session('errors')->get('photos'));
        foreach (['paper.pdf', 'trick.jpg', 'too-big.jpg', 'again.jpg'] as $name) {
            $this->assertStringContainsString($name, $said);
        }
        $this->assertSame([1, 2], [$ad->photos()->count(), $this->files()]);

        $this->write($ad, ['do' => 'upload', 'photos' => [$this->picture(2), $this->picture(3), $this->picture(4)]])->assertSessionHasErrors('photos');
        $this->assertSame([3, 6], [$ad->photos()->count(), $this->files()]);
        // One with far too many pixels is not opened at all.
        config(['hisabdali.ads.photo_pixels' => 1000]);
        $this->assertNull(AdPicture::read($this->scene(1, 100, 100)));
    }

    public function test_order_the_main_picture_and_removing_without_javascript(): void
    {
        $ad = $this->begin();
        $this->write($ad, ['do' => 'upload', 'photos' => [$this->picture(1), $this->picture(2), $this->picture(3)]]);
        [$a, $b, $c] = $ad->photos()->pluck('id')->all();
        $order = fn () => $ad->photos()->pluck('id')->all();
        $this->write($ad, ['do' => 'photo_first:'.$c]);
        $this->assertSame([$c, $a, $b], $order());
        $this->write($ad, ['do' => 'photo_up:'.$b]);
        $this->assertSame([$c, $b, $a], $order());
        $this->write($ad, ['do' => 'photo_down:'.$c]);
        $this->assertSame([$b, $c, $a], $order());
        $this->write($ad, ['do' => 'photo_remove:'.$b, 'title' => 'লেখাও রাখা থাকে এই চাপে']);
        $this->assertSame([$c, $a], $order());
        $this->assertSame(['লেখাও রাখা থাকে এই চাপে', 4], [$ad->refresh()->title, $this->files()]);

        // A picture of somebody else's ad cannot be moved or removed through one's own.
        $mine = $this->finished(5);
        $this->write($mine, ['do' => 'photo_remove:'.$c]);
        $this->assertSame([$c, $a], $order());
    }

    public function test_others_see_a_picture_only_while_the_ad_is_live(): void
    {
        $ad = $this->sentAd();
        $photo = $ad->photos()->sole();
        $see = fn () => $this->get(route('ads.photo', [$photo, 'small']));
        $this->assertStringContainsString('no-store', (string) $see()->assertOk()->headers->get('Cache-Control'));
        $this->actingAs($this->newPerson(), 'web');
        $see()->assertNotFound();
        $ad->forceFill(['listed_at' => now(), 'state' => Ad::LIVE, 'live_at' => now(), 'expires_at' => now()->addDay()])->save();
        $see()->assertOk();
        $this->signedOut();
        $see()->assertOk();
        $this->travel(2)->days();
        $see()->assertNotFound();
        $this->travelBack();
        $ad->forceFill(['state' => Ad::REJECTED])->save();
        $see()->assertNotFound();
        $this->get('/ads/photos/'.$photo->getKey().'/path')->assertNotFound();
    }

    public function test_the_same_picture_in_the_ad_of_another_is_found_for_both_and_refuses_nothing(): void
    {
        $first = $this->sentAd(7);
        $other = $this->newPerson();
        $this->actingAs($other, 'web');
        // Exactly the same file, the same one saved smaller, and a different one.
        $same = $this->sentAd(7);
        $like = $this->begin();
        $this->write($like, ['photos' => [$this->file($this->scene(7, 1200, 900, 60, 800))]]);
        $this->sendIt($like)->assertSessionHasNoErrors();
        $new = $this->sentAd(8);

        $this->assertSame([Ad::REVIEW, Ad::REVIEW, Ad::REVIEW], [$same->state, $like->refresh()->state, $new->state]);
        $repeated = Ad::query()->repeated()->pluck('id')->sort()->values()->all();
        $this->assertSame(collect([$first, $same, $like])->map->getKey()->sort()->values()->all(), $repeated);
        $this->assertSame([1, 1], [DB::table('ad_photo_matches')->where('exact', true)->count(), DB::table('ad_photo_matches')->where('exact', false)->count()]);

        // One's own picture in two of one's own ads is not that.
        $this->sentAd(8);
        $this->assertSame(2, DB::table('ad_photo_matches')->count());
        // Neither is a draft of another person: nobody hears of it.
        $this->actingAs($this->person, 'web');
        $this->finished(9);
        $this->actingAs($other, 'web');
        $this->sentAd(9);
        $this->assertSame(2, DB::table('ad_photo_matches')->count());
    }

    public function test_small_blurred_and_screen_shaped_pictures_only_get_a_warning(): void
    {
        $ad = $this->begin();
        $soft = imagecreatefromstring($this->scene(3, 1200, 900));
        $soft = imagescale($soft, 160);
        for ($i = 0; $i < 25; $i++) {
            imagefilter($soft, IMG_FILTER_GAUSSIAN_BLUR);
        }
        ob_start();
        imagejpeg(imagescale($soft, 1200, -1, IMG_BICUBIC), null, 90);
        $this->write($ad, ['photos' => [$this->picture(1), $this->picture(2, 'small.jpg', 400, 300), $this->file((string) ob_get_clean(), 'soft.jpg'), $this->picture(4, 'screen.jpg', 900, 1950)], 'do' => 'upload'])->assertSessionHasNoErrors();
        $this->assertSame([[], ['small'], ['blurred'], ['screenshot']], $ad->photos()->get()->map(fn (AdPhoto $p) => $p->warnings)->all());
        $this->get(route('ads.edit', $ad))->assertOk()->assertSee(__('classifieds.photo.warnings.screenshot'));
        $this->write($ad, ['do' => 'look']);
        $this->get(route('ads.look', $ad))->assertOk();
    }
}
