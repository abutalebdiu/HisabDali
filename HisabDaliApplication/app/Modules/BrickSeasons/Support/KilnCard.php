<?php

namespace App\Modules\BrickSeasons\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;

/** M72.01 Dashboard card "আজকের ভাটা": raw bricks of today, in the field, in the kiln, ready this season. No money. Reads only. Added by hand (batch 42). */
final class KilnCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $season = Seasons::running($b);

        if ($season === null) {
            return ['empty' => true, 'rows' => []];
        }

        $now = Kiln::now($season);
        $today = Kiln::flow($season, from: Seasons::today())[Seasons::today()]['made'] ?? 0;

        return ['empty' => false, 'rows' => array_map(fn (string $k, int $n) => ['label' => __('brick_seasons.card.'.$k), 'amount' => Display::quantity($n)], ['today', 'field', 'kiln', 'good'], [$today, $now['field'], $now['kiln'], $now['good']])];
    }
}
