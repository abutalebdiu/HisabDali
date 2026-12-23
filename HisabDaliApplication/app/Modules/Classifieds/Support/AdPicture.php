<?php

namespace App\Modules\Classifieds\Support;

use GdImage;

/**
 * M80.03 One picture of an ad, drawn anew with GD: turned the right way up,
 * smaller, with a small "HisabDali" in the corner. Nothing hidden in the file
 * (place, camera, time) is in what comes out. It also tells how the picture
 * looks: 64 bits that stay the same when it is saved again or made smaller,
 * and whether it seems too small, blurred or a phone's screen. What only a
 * person sees (a number or a logo in the picture) is left to the admin.
 * Added by hand (batch 19).
 */
final class AdPicture
{
    private function __construct(private readonly GdImage $image, private readonly bool $isPng) {}

    /** Null when it is no picture, or one so big that drawing it could stop the server. */
    public static function read(string $bytes): ?self
    {
        $size = @getimagesizefromstring($bytes);

        if ($size === false || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $size[0] < 1 || $size[1] < 1
            || $size[0] * $size[1] > (int) AdSettings::get('photo_pixels')) {
            return null;
        }

        self::makeRoom($size[0] * $size[1]);
        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            return null;
        }

        return new self(self::upright($image, $size[2] === IMAGETYPE_JPEG ? self::orientation($bytes) : 1), $size[2] === IMAGETYPE_PNG);
    }

    public function width(): int
    {
        return imagesx($this->image);
    }

    public function height(): int
    {
        return imagesy($this->image);
    }

    /** As a JPEG at most $side long, on white. @return array{bytes: string, width: int, height: int} */
    public function jpeg(int $side, bool $mark = true): array
    {
        $scale = min(1, $side / max($this->width(), $this->height()));
        [$w, $h] = [max(1, (int) round($this->width() * $scale)), max(1, (int) round($this->height() * $scale))];
        $out = imagecreatetruecolor($w, $h);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $this->image, 0, 0, 0, 0, $w, $h, $this->width(), $this->height());

        if ($mark) {
            self::stamp($out);
        }

        ob_start();
        imagejpeg($out, null, (int) AdSettings::get('photo_quality'));

        return ['bytes' => (string) ob_get_clean(), 'width' => $w, 'height' => $h];
    }

    /** How it looks, 16 hex signs: is each of 8 x 8 places lighter than the one to its right? Null for a plain surface, which looks like any other. */
    public function look(): ?string
    {
        $gray = $this->gray(9, 8);
        $all = array_merge(...$gray);

        if (max($all) - min($all) < 16) {
            return null;
        }

        $hex = '';
        for ($y = 0; $y < 8; $y++) {
            $byte = 0;
            for ($x = 0; $x < 8; $x++) {
                $byte = ($byte << 1) | ($gray[$y][$x] > $gray[$y][$x + 1] ? 1 : 0);
            }
            $hex .= sprintf('%02x', $byte);
        }

        return in_array($hex, [str_repeat('0', 16), str_repeat('f', 16)], true) ? null : $hex;
    }

    /** What the poster should look at again; a warning, not a refusal. @return list<string> small, blurred, screenshot */
    public function warnings(): array
    {
        [$long, $short] = [max($this->width(), $this->height()), min($this->width(), $this->height())];
        $out = [];

        if ($long < (int) AdSettings::get('small_side')) {
            $out[] = 'small';
        } elseif ($this->sharpness() < (float) AdSettings::get('sharp_least')) {
            $out[] = 'blurred';
        }

        // The screen of a phone is long and narrow; no camera takes such a picture. Screens are kept as PNG, photos are not.
        $ratio = $long / $short;
        if ($this->height() > $this->width() && ($ratio >= (float) AdSettings::get('screen_ratio') || ($this->isPng && $ratio >= 1.7))) {
            $out[] = 'screenshot';
        }

        return $out;
    }

    /** How strongly neighbouring places differ (the variance of the Laplacian): small when nothing in the picture is sharp. */
    public function sharpness(): float
    {
        $scale = min(1, 320 / max($this->width(), $this->height()));
        [$w, $h] = [max(3, (int) ($this->width() * $scale)), max(3, (int) ($this->height() * $scale))];
        $g = $this->gray($w, $h);
        [$n, $sum, $squares] = [0, 0.0, 0.0];

        for ($y = 1; $y < $h - 1; $y++) {
            for ($x = 1; $x < $w - 1; $x++) {
                $v = $g[$y - 1][$x] + $g[$y + 1][$x] + $g[$y][$x - 1] + $g[$y][$x + 1] - 4 * $g[$y][$x];
                $sum += $v;
                $squares += $v * $v;
                $n++;
            }
        }

        return $squares / $n - ($sum / $n) ** 2;
    }

    // -------------------------------------------------------------- inside

    /** @return list<list<int>> rows of 0 (dark) to 255 */
    private function gray(int $w, int $h): array
    {
        $small = imagecreatetruecolor($w, $h);
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
        imagecopyresampled($small, $this->image, 0, 0, 0, 0, $w, $h, $this->width(), $this->height());
        $rows = [];

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($small, $x, $y);
                $rows[$y][$x] = (int) round((($c >> 16) & 255) * 0.299 + (($c >> 8) & 255) * 0.587 + ($c & 255) * 0.114);
            }
        }

        return $rows;
    }

    /** White letters on a half dark plate in the lower right corner: seen on light and on dark, and no font file is needed. */
    private static function stamp(GdImage $image): void
    {
        $word = 'HisabDali';
        [$fw, $fh] = [imagefontwidth(5) * strlen($word), imagefontheight(5)];
        $plate = imagecreatetruecolor($fw + 10, $fh + 4);
        imagefill($plate, 0, 0, imagecolorallocate($plate, 25, 25, 25));
        imagestring($plate, 5, 5, 2, $word, imagecolorallocate($plate, 255, 255, 255));

        $w = (int) round(min(imagesx($image) * 0.22, 220));

        if ($w < 40) {
            return;
        }

        $h = (int) round($w * ($fh + 4) / ($fw + 10));
        $gap = (int) round($w * 0.08);
        $sized = imagecreatetruecolor($w, $h);
        imagecopyresampled($sized, $plate, 0, 0, 0, 0, $w, $h, $fw + 10, $fh + 4);
        imagecopymerge($image, $sized, imagesx($image) - $w - $gap, imagesy($image) - $h - $gap, 0, 0, $w, $h, 60);
    }

    /** The picture the way the camera was held, for whoever draws a photo again (SellerStores::redraw, batch 25). */
    public static function turned(GdImage $image, string $bytes): GdImage
    {
        return self::upright($image, self::orientation($bytes));
    }

    private static function upright(GdImage $image, int $orientation): GdImage
    {
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        $turn = [3 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90][$orientation] ?? 0;

        return $turn === 0 ? $image : (imagerotate($image, $turn, 0) ?: $image);
    }

    /** Which way the camera was held, 1 to 8, read from the file itself: the exif extension is not on every server. */
    private static function orientation(string $bytes): int
    {
        $at = 2;
        $end = strlen($bytes);

        while ($at + 4 <= $end && $bytes[$at] === "\xFF") {
            $marker = ord($bytes[$at + 1]);
            $length = unpack('n', $bytes, $at + 2)[1];

            if ($marker === 0xDA || $length < 2) {
                break;
            }

            if ($marker === 0xE1 && substr($bytes, $at + 4, 6) === "Exif\0\0") {
                return self::tiffOrientation(substr($bytes, $at + 10, $length - 8));
            }

            $at += 2 + $length;
        }

        return 1;
    }

    private static function tiffOrientation(string $tiff): int
    {
        $end = strlen($tiff);

        if ($end < 14) {
            return 1;
        }

        [$short, $long] = str_starts_with($tiff, 'II') ? ['v', 'V'] : ['n', 'N'];
        $at = unpack($long, $tiff, 4)[1];

        if ($at < 8 || $at + 2 > $end) {
            return 1;
        }

        $count = unpack($short, $tiff, $at)[1];

        for ($i = 0; $i < $count && $at + 2 + ($i + 1) * 12 <= $end; $i++) {
            $entry = $at + 2 + $i * 12;

            if (unpack($short, $tiff, $entry)[1] === 0x0112) {
                $value = unpack($short, $tiff, $entry + 8)[1];

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }

    /** GD keeps about five bytes for each pixel, twice while it turns the picture; the usual 128 MB are too few for a new phone's photo. */
    private static function makeRoom(int $pixels): void
    {
        $limit = trim((string) ini_get('memory_limit'));

        if ($limit === '-1') {
            return;
        }

        $have = (int) $limit * match (strtolower(substr($limit, -1))) {
            'g' => 1 << 30, 'm' => 1 << 20, 'k' => 1 << 10, default => 1
        };
        $need = memory_get_usage(true) + $pixels * 11 + (48 << 20);

        if ($have < $need) {
            @ini_set('memory_limit', (string) $need);
        }
    }
}
