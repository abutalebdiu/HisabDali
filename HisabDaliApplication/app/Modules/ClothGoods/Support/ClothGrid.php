<?php

namespace App\Modules\ClothGoods\Support;

use App\Support\BanglaInput;

/**
 * M62.01 Sizes, colours and designs somebody ticked or typed, as a grid of
 * what they can be together. '' stands where a good has none of a kind. The
 * digits of a size are English, so that ৪২ and 42 are one size; pages show
 * them in the language of the reader. Added by hand (batch 37).
 */
final class ClothGrid
{
    /** Longest word of each; the same as the columns. */
    public const LENGTHS = ['size' => 10, 'colour' => 20, 'design' => 20];

    /** Most of each, so that a page stays a page. */
    public const MOST = ['size' => 30, 'colour' => 20, 'design' => 10];

    private const LETTERS = ['FREE', 'XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL', '3XL', '4XL', '5XL'];

    /** @param list<string> $sizes @param list<string> $colours @param list<string> $designs each at least [''] */
    private function __construct(public readonly array $sizes, public readonly array $colours, public readonly array $designs) {}

    /** Out of a form or its old input: sizes (ticked), sizes_more, colours, designs (typed, with a comma between). @param array<string, mixed> $input */
    public static function of(array $input): self
    {
        $sizes = array_filter((array) ($input['sizes'] ?? []), is_string(...));

        return new self(self::sorted(self::words([...array_values($sizes), ...self::split($input['sizes_more'] ?? null)], 'size')) ?: [''], self::words(self::split($input['colours'] ?? null), 'colour') ?: [''], self::words(self::split($input['designs'] ?? null), 'design') ?: ['']);
    }

    /** @return list<array{size: string, colour: string, design: string, key: string}> */
    public function cells(): array
    {
        $out = [];

        foreach ($this->designs as $design) {
            foreach ($this->sizes as $size) {
                foreach ($this->colours as $colour) {
                    $out[] = ['size' => $size, 'colour' => $colour, 'design' => $design, 'key' => self::key($size, $colour, $design)];
                }
            }
        }

        return $out;
    }

    public function count(): int
    {
        return count($this->sizes) * count($this->colours) * count($this->designs);
    }

    /** Says which grid a page showed: when the words were changed after that, the ticks no longer fit. */
    public function mark(): string
    {
        return substr(sha1(json_encode([$this->sizes, $this->colours, $this->designs], JSON_UNESCAPED_UNICODE)), 0, 16);
    }

    public static function key(string $size, string $colour, string $design): string
    {
        return substr(sha1(json_encode([mb_strtolower($size), mb_strtolower($colour), mb_strtolower($design)], JSON_UNESCAPED_UNICODE)), 0, 16);
    }

    /** One word as it is kept. */
    public static function word(mixed $value, string $kind): string
    {
        $word = trim((string) BanglaInput::text(is_string($value) ? $value : ''));

        // 42 and ৪২ are one size; "xl" and "XL" too.
        return $kind === 'size' ? mb_strtoupper((string) BanglaInput::digits($word)) : $word;
    }

    /** S M L XL, then 38 40 42, then the others by name. @param list<string> $sizes @return list<string> */
    public static function sorted(array $sizes): array
    {
        $rank = function (string $size): array {
            $at = array_search($size, self::LETTERS, true);

            return match (true) {
                $at !== false => [0, (float) $at, $size],
                is_numeric($size) => [1, (float) $size, $size],
                default => [2, 0.0, $size],
            };
        };
        usort($sizes, fn ($a, $b) => $rank($a) <=> $rank($b));

        return $sizes;
    }

    /** @return list<string> */
    private static function split(mixed $typed): array
    {
        return is_string($typed) ? (preg_split('/[,،;\n]+/u', $typed) ?: []) : [];
    }

    /** Clean, none empty, each once whatever the capitals. @param list<string> $words @return list<string> */
    private static function words(array $words, string $kind): array
    {
        $out = [];

        foreach ($words as $word) {
            $word = self::word($word, $kind);
            $word === '' || $out[mb_strtolower($word)] ??= $word;
        }

        return array_values($out);
    }
}
