<?php

namespace App\Modules\BookWarnings\Support\Finders;

use App\Models\Business;
use App\Modules\BookWarnings\Support\Found;
use Carbon\CarbonImmutable;

/** M36.06 Looks at one topic of a business's books. Reads only, and sums in the database. Added by hand (batch 24). */
interface Finder
{
    /**
     * @param  array<string, int>  $n  the numbers of the level the business chose (config hisabdali.book_warnings.levels)
     * @param  CarbonImmutable  $since  entries written before this moment were read already
     * @return list<Found> new entries that stand out, and everything of the lasting kinds that is so now
     */
    public function find(Business $business, array $n, CarbonImmutable $since): array;
}
