<?php

namespace App\Modules\AdRatings\Models;

use App\Modules\Classifieds\Support\AdSettings;
use App\Support\Display;
use Illuminate\Database\Eloquent\Model;

/** M80.15 The added stars of one person who posts ads. Written only by AdRatingSums. Added by hand (batch 24). */
class AdRatingSum extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    protected $table = 'ad_rating_sums';

    protected $guarded = ['*'];

    /** Values of somebody nobody said anything about yet. */
    protected $attributes = ['ratings' => 0, 'stars' => 0, 's1' => 0, 's2' => 0, 's3' => 0, 's4' => 0, 's5' => 0, 'hidden' => 0];

    protected function casts(): array
    {
        return array_fill_keys(array_keys($this->attributes), 'integer');
    }

    /** "৪.৬", cut and never rounded up; null while too few wrote, or opinions are switched off. */
    public function average(): ?string
    {
        if (! AdSettings::get('ratings_on') || $this->ratings < max(1, (int) AdSettings::get('rating_shown_from'))) {
            return null;
        }

        $tenths = intdiv($this->stars * 10, $this->ratings);

        return Display::digits(intdiv($tenths, 10).'.'.$tenths % 10);
    }
}
