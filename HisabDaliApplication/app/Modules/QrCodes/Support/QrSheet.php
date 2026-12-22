<?php

namespace App\Modules\QrCodes\Support;

use App\Modules\QrCodes\Models\QrCode;
use Illuminate\Support\Collection;

/**
 * M35.01 The A4 pages of a sticker print: how big each one is, and which
 * code sits where. "full" is one big sign on a page, for a wall or a gate.
 * Added by hand (batch 18).
 */
final class QrSheet
{
    public const SIZES = ['small', 'medium', 'large', 'full'];

    private const A4 = [210, 297];

    /** Millimetres under the picture for the words. */
    private const WORDS = ['small' => 13, 'medium' => 17, 'large' => 25, 'full' => 60];

    /** @return array{cols: int, rows: int, per_page: int, width: float, height: float, side: float} in mm */
    public static function layout(string $size, ?array $settings = null): array
    {
        $cols = $size === 'full' ? 1 : (int) ($settings[$size.'_cols'] ?? QrSettings::get($size.'_cols'));
        $rows = $size === 'full' ? 1 : (int) ($settings[$size.'_rows'] ?? QrSettings::get($size.'_rows'));
        $margin = (float) QrSettings::get('page_margin');
        $gap = (float) QrSettings::get('gap');
        // One millimetre less in height: a browser that rounds up must not push the last row to a new page.
        $width = floor((self::A4[0] - 2 * $margin - ($cols - 1) * $gap) / $cols * 10) / 10;
        $height = floor((self::A4[1] - 1 - 2 * $margin - ($rows - 1) * $gap) / $rows * 10) / 10;

        return ['cols' => $cols, 'rows' => $rows, 'per_page' => $cols * $rows, 'width' => $width, 'height' => $height,
            'side' => round(max(0, min($width - 4, $height - self::WORDS[$size])), 1)];
    }

    /** Is the picture still big enough for a phone? */
    public static function readable(string $size, ?array $settings = null): bool
    {
        return self::layout($size, $settings)['side'] >= (float) QrSettings::get('min_side');
    }

    /**
     * Pages of places; null is a place left empty, for a sheet that was
     * partly used before.
     *
     * @param  Collection<int, QrCode>  $codes
     * @return list<list<?QrCode>>
     */
    public static function pages(Collection $codes, string $size, int $copies, int $skip = 0): array
    {
        $places = array_fill(0, max(0, $skip), null);

        foreach ($codes as $code) {
            array_push($places, ...array_fill(0, max(1, $copies), $code));
        }

        return $codes->isEmpty() ? [] : array_chunk($places, self::layout($size)['per_page']);
    }
}
