<?php

namespace App\Modules\ShopReviews\Models;

use App\Modules\ShopReviews\Support\ReviewSettings;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M20.03 The added stars of one product, or of a whole shop (online_listing_id empty). Written only by RatingSums. Added by hand (batch 17). */
class RatingSum extends Model
{
    use HasUuids;

    protected $table = 'rating_sums';

    protected $guarded = ['*'];

    /** Values of one nobody reviewed yet. */
    protected $attributes = [
        'reviews' => 0, 'stars' => 0, 's1' => 0, 's2' => 0, 's3' => 0, 's4' => 0, 's5' => 0, 'hidden' => 0,
        'ratings' => 0, 'as_described' => 0, 'sending' => 0, 'talking' => 0,
    ];

    protected function casts(): array
    {
        return array_fill_keys(array_keys($this->attributes), 'integer');
    }

    /** The average in tenths, cut and never rounded up (50 only when everybody gave five); null while too few wrote. */
    public function tenths(): ?int
    {
        return $this->reviews < max(1, (int) ReviewSettings::get('shown_from')) ? null : intdiv($this->stars * 10, $this->reviews);
    }

    /** "৪.৬", or null while too few wrote. */
    public function average(): ?string
    {
        return ($t = $this->tenths()) === null ? null : self::text($t);
    }

    /** One of the seller's three stars, "৪.৬"; null while too few gave them. */
    public function part(string $part): ?string
    {
        return $this->ratings < max(1, (int) ReviewSettings::get('shown_from')) ? null : self::text(intdiv($this->{$part} * 10, $this->ratings));
    }

    private static function text(int $tenths): string
    {
        return Display::digits(intdiv($tenths, 10).'.'.$tenths % 10);
    }
}
