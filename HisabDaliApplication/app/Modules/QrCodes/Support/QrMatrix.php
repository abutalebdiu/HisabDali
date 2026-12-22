<?php

namespace App\Modules\QrCodes\Support;

use InvalidArgumentException;

/**
 * M35.01 Makes a QR code on the server, with no package (there is none in
 * vendor): byte mode, versions 1 to 10, error correction M or Q, as in
 * ISO/IEC 18004. Q can still be read when about a quarter of the sticker is
 * dirty or torn. Added by hand (batch 18).
 *
 *     QrMatrix::of('https://…')           list of rows of true (dark) and false
 *     QrMatrix::svg('https://…', 40)      an <svg> 40 mm wide, with the quiet zone of 4 modules
 */
final class QrMatrix
{
    private const PER_BLOCK = ['M' => [10, 16, 26, 18, 24, 16, 18, 22, 22, 26], 'Q' => [13, 22, 18, 26, 18, 24, 18, 22, 20, 24]];

    private const BLOCKS = ['M' => [1, 1, 1, 2, 2, 4, 4, 4, 5, 5], 'Q' => [1, 1, 2, 2, 4, 4, 6, 6, 8, 8]];

    private const FORMAT = ['M' => 0, 'Q' => 3];

    private const QUIET = 4;

    /** @var list<list<bool>> */
    private array $dark;

    /** @var list<list<bool>> squares that are not data */
    private array $fixed;

    private function __construct(private readonly int $version, private readonly int $size, private readonly string $level)
    {
        $this->dark = $this->fixed = array_fill(0, $size, array_fill(0, $size, false));
    }

    /**
     * @param  int|null  $mask  0 to 7 for a test; null picks the best one
     * @return list<list<bool>>
     */
    public static function of(string $text, string $level = 'Q', ?int $mask = null): array
    {
        if (! isset(self::FORMAT[$level])) {
            throw new InvalidArgumentException('Unknown error correction level.');
        }

        for ($version = 1; ; $version++) {
            if ($version > 10) {
                throw new InvalidArgumentException('Too long for a QR code here.');
            }
            // Mode (4 bits), length (8 or 16 bits), the bytes.
            if (4 + ($version < 10 ? 8 : 16) + strlen($text) * 8 <= self::dataWords($version, $level) * 8) {
                break;
            }
        }

        $code = new self($version, $version * 4 + 17, $level);
        $code->drawFixed();
        $code->drawWords(self::withCorrection(self::words($text, $version, $level), $version, $level));
        $mask ??= $code->bestMask();
        $code->applyMask($mask);
        $code->drawFormat($mask);

        return $code->dark;
    }

    /** One <svg>; the width is in mm, or none (it then fills its box). The label is what a screen reader says. */
    public static function svg(string $text, ?float $mm = null, string $label = 'QR', string $level = 'Q'): string
    {
        $rows = self::of($text, $level);
        $side = count($rows) + self::QUIET * 2;
        $path = '';

        foreach ($rows as $y => $row) {
            for ($x = 0; $x < count($row); $x++) {
                if ($row[$x]) {
                    $from = $x;
                    while ($x + 1 < count($row) && $row[$x + 1]) {
                        $x++;
                    }
                    $path .= 'M'.($from + self::QUIET).' '.($y + self::QUIET).'h'.($x - $from + 1).'v1H'.($from + self::QUIET).'z';
                }
            }
        }

        $width = $mm === null ? '' : ' width="'.round($mm, 1).'mm" height="'.round($mm, 1).'mm"';

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$side.' '.$side.'"'.$width.' role="img" aria-label="'.e($label).'" shape-rendering="crispEdges">'
            .'<rect width="'.$side.'" height="'.$side.'" fill="#fff"/><path d="'.$path.'" fill="#000"/></svg>';
    }

    // ---------------------------------------------------------------- words

    private static function rawWords(int $version): int
    {
        $bits = (16 * $version + 128) * $version + 64;

        if ($version >= 2) {
            $align = intdiv($version, 7) + 2;
            $bits -= (25 * $align - 10) * $align - 55;
            $bits -= $version >= 7 ? 36 : 0;
        }

        return intdiv($bits, 8);
    }

    private static function dataWords(int $version, string $level): int
    {
        return self::rawWords($version) - self::PER_BLOCK[$level][$version - 1] * self::BLOCKS[$level][$version - 1];
    }

    /** @return list<int> */
    private static function words(string $text, int $version, string $level): array
    {
        $room = self::dataWords($version, $level);
        $bits = '0100'.str_pad(decbin(strlen($text)), $version < 10 ? 8 : 16, '0', STR_PAD_LEFT);

        foreach (str_split($text) as $char) {
            $bits .= $text === '' ? '' : str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $bits .= str_repeat('0', min(4, $room * 8 - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $words = array_map(fn (string $b) => (int) bindec($b), str_split($bits, 8));

        for ($i = 0; count($words) < $room; $i++) {
            $words[] = $i % 2 === 0 ? 0xEC : 0x11;
        }

        return $words;
    }

    /**
     * @param  list<int>  $data
     * @return list<int> blocks with their correction words, taken in turns
     */
    private static function withCorrection(array $data, int $version, string $level): array
    {
        $blocks = self::BLOCKS[$level][$version - 1];
        $extra = self::PER_BLOCK[$level][$version - 1];
        $raw = self::rawWords($version);
        $short = $blocks - $raw % $blocks;
        $length = intdiv($raw, $blocks) - $extra;
        $divisor = self::divisor($extra);
        $parts = $checks = $out = [];

        for ($i = 0, $at = 0; $i < $blocks; $i++) {
            $take = $length + ($i < $short ? 0 : 1);
            $parts[$i] = array_slice($data, $at, $take);
            $checks[$i] = self::remainder($parts[$i], $divisor);
            $at += $take;
        }

        foreach ([[$parts, $length + 1], [$checks, $extra]] as [$rows, $most]) {
            for ($n = 0; $n < $most; $n++) {
                foreach ($rows as $row) {
                    if (isset($row[$n])) {
                        $out[] = $row[$n];
                    }
                }
            }
        }

        return $out;
    }

    /** @return list<int> */
    private static function divisor(int $degree): array
    {
        $out = array_fill(0, $degree, 0);
        $out[$degree - 1] = 1;

        for ($i = 0, $root = 1; $i < $degree; $i++, $root = self::times($root, 2)) {
            for ($j = 0; $j < $degree; $j++) {
                $out[$j] = self::times($out[$j], $root) ^ ($out[$j + 1] ?? 0);
            }
        }

        return $out;
    }

    /** @return list<int> */
    private static function remainder(array $data, array $divisor): array
    {
        $out = array_fill(0, count($divisor), 0);

        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($out);
            $out[] = 0;
            foreach ($divisor as $i => $d) {
                $out[$i] ^= self::times($d, $factor);
            }
        }

        return $out;
    }

    /** Product in GF(2^8) with 0x11D. */
    private static function times(int $x, int $y): int
    {
        for ($z = 0, $i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }

    // -------------------------------------------------------------- drawing

    private function set(int $x, int $y, bool $dark): void
    {
        $this->dark[$y][$x] = $dark;
        $this->fixed[$y][$x] = true;
    }

    private function drawFixed(): void
    {
        $last = $this->size - 1;

        for ($i = 0; $i < $this->size; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }

        foreach ([[3, 3], [$last - 3, 3], [3, $last - 3]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    [$x, $y, $far] = [$cx + $dx, $cy + $dy, max(abs($dx), abs($dy))];
                    if ($x >= 0 && $x <= $last && $y >= 0 && $y <= $last) {
                        $this->set($x, $y, $far !== 2 && $far !== 4);
                    }
                }
            }
        }

        $at = $this->alignment();
        $end = count($at) - 1;

        foreach ($at as $i => $cx) {
            foreach ($at as $j => $cy) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $end) || ($i === $end && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }

        $this->drawFormat(0);
        $this->drawVersion();
    }

    /** @return list<int> */
    private function alignment(): array
    {
        if ($this->version === 1) {
            return [];
        }

        $count = intdiv($this->version, 7) + 2;
        $step = intdiv($this->version * 8 + $count * 3 + 5, $count * 4 - 4) * 2;
        $out = [6];

        for ($i = $count - 2; $i >= 0; $i--) {
            $out[] = $this->size - 7 - $i * $step;
        }

        return $out;
    }

    private function drawFormat(int $mask): void
    {
        $data = self::FORMAT[$this->level] << 3 | $mask;
        $rest = $data;

        for ($i = 0; $i < 10; $i++) {
            $rest = ($rest << 1) ^ (($rest >> 9) * 0x537);
        }

        $bits = ($data << 10 | $rest) ^ 0x5412;
        $bit = fn (int $i) => (($bits >> $i) & 1) !== 0;

        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, $bit($i));
        }
        $this->set(8, 7, $bit(6));
        $this->set(8, 8, $bit(7));
        $this->set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($this->size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $this->size - 15 + $i, $bit($i));
        }
        $this->set(8, $this->size - 8, true);
    }

    private function drawVersion(): void
    {
        if ($this->version < 7) {
            return;
        }

        $rest = $this->version;
        for ($i = 0; $i < 12; $i++) {
            $rest = ($rest << 1) ^ (($rest >> 11) * 0x1F25);
        }
        $bits = $this->version << 12 | $rest;

        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) !== 0;
            $a = $this->size - 11 + $i % 3;
            $b = intdiv($i, 3);
            $this->set($a, $b, $dark);
            $this->set($b, $a, $dark);
        }
    }

    /** @param list<int> $words */
    private function drawWords(array $words): void
    {
        $i = 0;
        $bits = count($words) * 8;

        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            $right = $right === 6 ? 5 : $right;
            for ($v = 0; $v < $this->size; $v++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $y = (($right + 1) & 2) === 0 ? $this->size - 1 - $v : $v;
                    if (! $this->fixed[$y][$x] && $i < $bits) {
                        $this->dark[$y][$x] = (($words[$i >> 3] >> (7 - ($i & 7))) & 1) !== 0;
                        $i++;
                    }
                }
            }
        }
    }

    // -------------------------------------------------------------- masking

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                $flip = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    7 => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                    default => throw new InvalidArgumentException('A mask is 0 to 7.'),
                };
                if ($flip && ! $this->fixed[$y][$x]) {
                    $this->dark[$y][$x] = ! $this->dark[$y][$x];
                }
            }
        }
    }

    private function bestMask(): int
    {
        $best = 0;
        $least = PHP_INT_MAX;

        for ($mask = 0; $mask < 8; $mask++) {
            $this->applyMask($mask);
            $this->drawFormat($mask);
            $points = $this->points();
            $this->applyMask($mask); // the same mask again takes it off

            if ($points < $least) {
                [$best, $least] = [$mask, $points];
            }
        }

        return $best;
    }

    /** The four rules of the standard for a code that is easy to read: fewer points are better. */
    private function points(): int
    {
        $points = 0;
        $dark = 0;
        $rows = array_map(fn (array $row) => implode('', array_map(fn (bool $d) => $d ? '1' : '0', $row)), $this->dark);
        $columns = [];

        for ($x = 0; $x < $this->size; $x++) {
            $columns[] = implode('', array_column(array_map(str_split(...), $rows), $x));
        }

        foreach ([...$rows, ...$columns] as $line) {
            preg_match_all('/0{5,}|1{5,}/', $line, $runs);
            foreach ($runs[0] as $run) {
                $points += strlen($run) - 2;
            }
            foreach (['10111010000', '00001011101'] as $like) {
                for ($at = 0; ($at = strpos($line, $like, $at)) !== false; $at++) {
                    $points += 40;
                }
            }
        }

        foreach ($rows as $y => $row) {
            $dark += substr_count($row, '1');
            for ($x = 0; $y + 1 < $this->size && $x + 1 < $this->size; $x++) {
                if ($row[$x] === $row[$x + 1] && $row[$x] === $rows[$y + 1][$x] && $row[$x] === $rows[$y + 1][$x + 1]) {
                    $points += 3;
                }
            }
        }

        $all = $this->size * $this->size;

        return $points + max(0, intdiv(abs($dark * 20 - $all * 10) + $all - 1, $all) - 1) * 10;
    }
}
