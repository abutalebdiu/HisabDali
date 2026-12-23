<?php

namespace App\Modules\Livestock\Support;

/** M30.02 How many there are of an animal (0 or 1), a batch, or a whole group or pond. Added by hand (batch 25). */
final readonly class HeadCount
{
    /**
     * @param  int  $in  bought, born or there from before
     * @param  int  $counted  what countings put right, up or down
     * @param  bool  $estimated  fish: nobody can count them in the water
     * @param  array<string, int>  $kinds  alive by livestock_batch_kinds.id; "" for rows without a kind
     */
    public function __construct(
        public int $alive = 0, public int $in = 0, public int $dead = 0, public int $sold = 0, public int $given = 0, public int $home = 0, public int $other = 0,
        public int $counted = 0, public bool $estimated = false, public array $kinds = [],
    ) {}
}
