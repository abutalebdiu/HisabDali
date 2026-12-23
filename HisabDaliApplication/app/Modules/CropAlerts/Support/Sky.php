<?php

namespace App\Modules\CropAlerts\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Weather\Support\Forecasts;
use App\Modules\Weather\Support\PlaceForecast;
use Closure;

/**
 * M28.02 The forecast for the plots of one business during one look: each
 * place is read once. Null when nobody told anything, or when what was told
 * is too old to act on; then only the calendar speaks. Added by hand (batch 25).
 */
final class Sky
{
    /** For tests: fn (Business, ?Asset): ?PlaceForecast. */
    private static ?Closure $made = null;

    /** @var array<string, ?PlaceForecast> */
    private array $kept = [];

    public function __construct(private readonly Business $business) {}

    public static function fake(?Closure $made): void
    {
        self::$made = $made;
    }

    public function over(?Asset $plot): ?PlaceForecast
    {
        $key = $plot === null || ($plot->upazila_id === null && $plot->district_id === null) ? 'own' : $plot->district_id.'|'.$plot->upazila_id;

        return array_key_exists($key, $this->kept) ? $this->kept[$key] : $this->kept[$key] = $this->read($key === 'own' ? null : $plot);
    }

    /** What stands for the place in the key of an alert. */
    public function placeKey(?Asset $plot): string
    {
        $forecast = $this->over($plot);

        return $forecast?->place_id ?? substr(md5((string) $forecast?->place), 0, 12);
    }

    private function read(?Asset $plot): ?PlaceForecast
    {
        $forecast = match (true) {
            self::$made !== null => (self::$made)($this->business, $plot),
            $plot === null => Forecasts::forBusiness($this->business),
            default => Forecasts::forAsset($plot),
        };

        if ($forecast === null || $forecast->days === [] || ($forecast->stale && $forecast->fetched_at->lt(now()->subHours((int) AlertSettings::get('stale_hours'))))) {
            return null;
        }

        return $forecast;
    }
}
