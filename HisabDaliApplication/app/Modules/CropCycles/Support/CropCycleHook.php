<?php

namespace App\Modules\CropCycles\Support;

use App\Models\Activity;
use App\Models\Operation;
use App\Modules\Stock\Support\Costing;

/**
 * The crop cycle's hook on the shared operation service
 * (OperationSettings "hooks.crop_cycle"). Added by hand.
 *
 *  - onTransition: the start date moved (planned → active on another day)
 *    → list-made tasks follow (FR-M06.04-08). Completing a cycle posts the
 *    cost true-up (BR-M06.01-08, Stock Costing::completeCycle, M13.07) and
 *    reopening it reverses that true-up (BR-M06.01-09, reopenCycle);
 *  - onActivity: a sowing or transplanting saved, edited or cancelled moves
 *    the tasks counted from it (BR-M06.04-03, -05).
 */
final class CropCycleHook
{
    public static function onTransition(Operation $cycle, string $from, string $to, ?string $oldStart = null): void
    {
        if ($oldStart !== null && $cycle->starts_on?->toDateString() !== $oldStart) {
            CropCalendar::reanchor($cycle);
        }

        if ($to === 'completed' && $from !== 'completed') {
            Costing::completeCycle($cycle);
        } elseif ($from === 'completed' && $to !== 'completed') {
            Costing::reopenCycle($cycle);
        }
    }

    public static function onActivity(Operation $cycle, Activity $activity, string $event, ?string $oldDoneOn = null): void
    {
        if (in_array($activity->activity_type, ['sowing', 'transplanting'], true)) {
            CropCalendar::reanchor($cycle);
        }

        // M06.03 (batch 8): cancel reverses the activity's input use; a new date replaces it.
        if (class_exists(\App\Modules\InputUse\Support\InputUses::class)) {
            \App\Modules\InputUse\Support\InputUses::onActivity($cycle, $activity, $event, $oldDoneOn);
        }
    }
}
