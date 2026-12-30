<?php

namespace App\Modules\Ai\Support;

use App\Modules\Ai\Models\AiCall;
use Carbon\CarbonImmutable;

/**
 * Retention of the AI call log (Part 1 §5.9 "AI logs", BR-M36.01-12):
 * masked input and answer texts are cleared after ai.log_days (90); the
 * row, its counts, hash and cost stay. Added by hand. Run daily from
 * routes/console.php (see the batch report, schedules).
 */
final class AiLog
{
    /** Clear the texts of rows older than ai.log_days. Returns the number of rows cleared. */
    public static function purgeText(?CarbonImmutable $now = null): int
    {
        $before = \App\Support\Privacy\Retention::before('ai_inputs', ($now ?? CarbonImmutable::now())->subDays((int) AiSettings::get('log_days')), $now);

        return \App\Support\Privacy\Retention::free(AiCall::query(), 'ai_inputs', 'business_id', ['user_id'])
            ->where('created_at', '<', $before)
            ->whereNull('text_purged_at')
            ->where(fn ($q) => $q->whereNotNull('masked_input')->orWhereNotNull('masked_output'))
            ->update(['masked_input' => null, 'masked_output' => null, 'text_purged_at' => now()]);
    }
}
