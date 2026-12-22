<?php

namespace App\Modules\QrCodes\Tests;

use App\Modules\QrCodes\Support\QrMatrix;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * M35.01 The QR picture. The expected patterns were made with another
 * program (Kazuhiko Arase's QRCode, the one in npm) for the same text, size
 * and mask; readBack() also reads the text out of the finished squares.
 * Added by hand (batch 18).
 */
class QrMatrixTest extends TestCase
{
    private const URL = 'https://hisabdali.com/q/k7m2p9x4w8t3n6r5';

    public function test_the_squares_are_the_same_as_those_of_another_program(): void
    {
        foreach (self::KNOWN as [$text, $level, $mask, $size, $sum]) {
            $rows = QrMatrix::of($text, $level, $mask);
            $this->assertCount($size, $rows);
            $this->assertSame($sum, md5(implode('', array_map(fn ($row) => implode('', array_map(fn ($d) => $d ? '1' : '0', $row)), $rows))), $text.' '.$level.$mask);
        }
    }

    public function test_the_text_can_be_read_back(): void
    {
        foreach (['a', self::URL, 'বাংলা লেখা', str_repeat('hisab ', 20)] as $text) {
            foreach (['M', 'Q'] as $level) {
                $this->assertSame($text, $this->readBack(QrMatrix::of($text, $level), $level));
            }
        }
    }

    public function test_a_text_that_is_too_long_or_an_unknown_level_is_refused(): void
    {
        foreach ([[str_repeat('x', 400), 'Q'], ['x', 'Z']] as [$text, $level]) {
            try {
                QrMatrix::of($text, $level);
                $this->fail('Made: '.$level);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_svg_has_its_quiet_zone_and_nothing_to_load(): void
    {
        $svg = QrMatrix::svg(self::URL, 40, 'নম্বর "১"');
        $side = count(QrMatrix::of(self::URL)) + 8;
        $this->assertStringContainsString('viewBox="0 0 '.$side.' '.$side.'" width="40mm" height="40mm"', $svg);
        $this->assertStringContainsString('নম্বর &quot;১&quot;', $svg);
        $this->assertStringNotContainsString(self::URL, $svg);
        $this->assertSame(1, preg_match('/<path d="M4 4h7v1H4z/', $svg));
        $this->assertNotFalse(simplexml_load_string($svg));
    }

    /** Reads the bytes of versions with all blocks of the same or one longer length, as a phone does after correction. */
    private function readBack(array $rows, string $level): string
    {
        $size = count($rows);
        $version = ($size - 17) / 4;
        $bits = 0;
        foreach ([0, 1, 2, 3, 4, 5, 7, 8] as $i => $y) {
            $bits |= ($rows[$y][8] ? 1 : 0) << $i;
        }
        foreach ([7, 5, 4, 3, 2, 1, 0] as $i => $x) {
            $bits |= ($rows[8][$x] ? 1 : 0) << ($i + 8);
        }
        $format = ($bits ^ 0x5412) >> 10;
        $this->assertSame(['M' => 0, 'Q' => 3][$level], $format >> 3);
        $mask = $format & 7;

        $fixed = $this->fixed((int) $version, $size);
        $stream = '';
        for ($right = $size - 1, $up = true; $right > 0; $right -= 2, $up = ! $up) {
            $right -= $right === 6 ? 1 : 0;
            for ($v = 0; $v < $size; $v++) {
                $y = $up ? $size - 1 - $v : $v;
                foreach ([$right, $right - 1] as $x) {
                    if (! isset($fixed[$y.':'.$x])) {
                        $stream .= $rows[$y][$x] !== $this->flips($mask, $x, $y) ? '1' : '0';
                    }
                }
            }
        }
        $words = array_map(bindec(...), array_filter(str_split($stream, 8), fn ($b) => strlen($b) === 8));

        // [blocks, words of data in the short ones, longer blocks] of the sizes used here.
        [$blocks, $short, $long] = self::SHAPES[$level.$version];
        $data = array_fill(0, $blocks, []);
        $at = 0;
        for ($n = 0; $n <= $short; $n++) {
            for ($b = 0; $b < $blocks; $b++) {
                if ($n < $short || $b >= $blocks - $long) {
                    $data[$b][] = $words[$at++];
                }
            }
        }
        $all = implode('', array_map(fn ($w) => str_pad(decbin($w), 8, '0', STR_PAD_LEFT), array_merge(...$data)));
        $this->assertSame('0100', substr($all, 0, 4));
        $count = $version < 10 ? 8 : 16;
        $length = bindec(substr($all, 4, $count));

        return implode('', array_map(fn ($b) => chr((int) bindec($b)), str_split(substr($all, 4 + $count, $length * 8), 8)));
    }

    /** @return array<string, true> */
    private function fixed(int $version, int $size): array
    {
        $out = [];
        for ($i = 0; $i < $size; $i++) {
            $out['6:'.$i] = $out[$i.':6'] = true;
        }
        for ($a = 0; $a < 9; $a++) {
            for ($b = 0; $b < 9; $b++) {
                $out[$a.':'.$b] = true;
                if ($b < 8) {
                    $out[$a.':'.($size - 1 - $b)] = $out[($size - 1 - $b).':'.$a] = true;
                }
            }
        }
        $centres = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]][$version];
        foreach ($centres as $y) {
            foreach ($centres as $x) {
                if (! (($x === 6 && $y === 6) || ($x === 6 && $y === $size - 7) || ($x === $size - 7 && $y === 6))) {
                    for ($d = 0; $d < 25; $d++) {
                        $out[($y - 2 + intdiv($d, 5)).':'.($x - 2 + $d % 5)] = true;
                    }
                }
            }
        }
        if ($version >= 7) {
            for ($i = 0; $i < 18; $i++) {
                $out[intdiv($i, 3).':'.($size - 11 + $i % 3)] = $out[($size - 11 + $i % 3).':'.intdiv($i, 3)] = true;
            }
        }

        return $out;
    }

    private function flips(int $mask, int $x, int $y): bool
    {
        return [
            ($x + $y) % 2, $y % 2, $x % 3, ($x + $y) % 3, (intdiv($x, 3) + intdiv($y, 2)) % 2,
            $x * $y % 2 + $x * $y % 3, ($x * $y % 2 + $x * $y % 3) % 2, (($x + $y) % 2 + $x * $y % 3) % 2,
        ][$mask] === 0;
    }

    private const SHAPES = [
        'M1' => [1, 16, 0], 'Q1' => [1, 13, 0], 'M2' => [1, 28, 0], 'Q2' => [1, 22, 0], 'M3' => [1, 44, 0], 'Q3' => [2, 17, 0], 'M4' => [2, 32, 0], 'Q4' => [2, 24, 0],
        'M5' => [2, 43, 0], 'Q5' => [4, 15, 2], 'M6' => [4, 27, 0], 'Q6' => [4, 19, 0], 'M7' => [4, 31, 0], 'Q7' => [6, 14, 4], 'M8' => [4, 38, 2], 'Q8' => [6, 18, 2],
        'M9' => [5, 36, 2], 'Q9' => [8, 16, 4], 'M10' => [5, 43, 1], 'Q10' => [8, 19, 2],
    ];

    /** [text, level, mask, squares a side, md5 of the squares as 0 and 1]. */
    private const KNOWN = [
        ['HISAB', 'M', 0, 21, '9b045b351f9bc1fcac8a532f566026e0'],
        ['HISAB', 'Q', 5, 21, '2a6c3251992c3a9322c4a3a213197dd6'],
        [self::URL, 'Q', 2, 33, '6ac59fb8c5dfb46e72aa01957f6392cf'],
        [self::URL, 'Q', 3, 33, '58181669df70ecd7bf3558a9a617816d'],
        [self::URL, 'M', 7, 29, '9a4bdbce5fb37bc92ffdbf4fecf5dfb4'],
        ['xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx', 'Q', 4, 53, 'b8f210eb48827afb579373d596a9cdd7'],
        ['xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx', 'M', 6, 45, '8424436c52bd141266e47dcbc4fdfacf'],
        ['xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx', 'Q', 1, 57, '812bb061e2dfbc7a407f6392e71e62d4'],
    ];
}
