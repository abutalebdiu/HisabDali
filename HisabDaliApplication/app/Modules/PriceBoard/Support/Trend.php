<?php

namespace App\Modules\PriceBoard\Support;

use App\Modules\MarketPrices\Support\PriceBook;
use Illuminate\Support\Carbon;

/** M29.02 How the price of one thing moved in a place or at a market: the days asked for, and this year month by month beside the last. Added by hand (batch 25). */
final readonly class Trend
{
    public const DAYS = [30, 90, 365];

    private function __construct(
        public string $from,
        public string $to,
        /** @var list<array{day: string, low: int, high: int, middle: int, markets: int, checked: bool}> days with a price, oldest first */
        public array $days,
        /** @var list<array{month: int, last: ?int, this: ?int}> only when last year has prices */
        public array $months,
        public int $year,
    ) {}

    public static function days(mixed $value): int
    {
        return is_numeric($value) && in_array((int) $value, self::DAYS, true) ? (int) $value : self::DAYS[0];
    }

    /** $area is market, upazila, district, division or country. */
    public static function of(string $subjectId, string $area, ?string $placeId, int $days, ?string $kind): self
    {
        $today = Carbon::parse(PriceBook::today());
        $from = $today->copy()->subDays($days - 1)->toDateString();
        $begin = min($from, ($today->year - 1).'-01-01');
        // One question for both parts.
        $all = PriceBook::series($subjectId, $area === 'country' ? null : $placeId, $begin, $today->toDateString(), $area === 'country' ? 'market' : $area, $kind);

        return new self($from, $today->toDateString(), array_values(array_filter($all, fn (array $d) => $d['day'] >= $from)), self::years($all, $today->year), $today->year);
    }

    private static function years(array $all, int $year): array
    {
        $months = PriceBook::months($all);
        $out = [];
        $known = false;

        for ($m = 1; $m <= 12; $m++) {
            $last = $months[sprintf('%d-%02d', $year - 1, $m)]['middle'] ?? null;
            $now = $months[sprintf('%d-%02d', $year, $m)]['middle'] ?? null;
            $known = $known || $last !== null;

            if ($last !== null || $now !== null) {
                $out[] = ['month' => $m, 'last' => $last, 'this' => $now];
            }
        }

        return $known ? $out : [];
    }
}
