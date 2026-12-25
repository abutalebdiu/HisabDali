<?php

namespace App\Modules\Home\Support;

use App\Models\Business;
use App\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * May AI read the book of a home? No, until the owner switches it on
 * (/panel/home_privacy): the plan (Plan 01, part ছ) sends no personal account
 * to AI otherwise. AiGateway, the only way to an AI model, asks here before
 * anything leaves. Kept as businesses.settings "home_ai": on, at, by. A
 * family has one switch, its owner's; besides it every person's own consent
 * to AI counts as before (M26.04).
 *
 * Added by hand (batch 32).
 */
final class HomeAi
{
    /** True for every business that is no home. */
    public static function allowed(Business $business): bool
    {
        return ! Home::isPrivate($business) || self::state($business)['on'];
    }

    /** @return array{on: bool, at: ?string, by: ?string} */
    public static function state(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['home_ai'] ?? []);

        return ['on' => (bool) ($saved['on'] ?? false), 'at' => $saved['at'] ?? null, 'by' => $saved['by'] ?? null];
    }

    public static function set(Business $business, bool $on, User $by): void
    {
        DB::transaction(function () use ($business, $on, $by) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::state($row)['on'];

            if ($old === $on) {
                return;
            }

            $row->forceFill(['settings' => ['home_ai' => ['on' => $on, 'at' => now()->toIso8601String(), 'by' => (string) $by->getKey()]] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            Audit::record('home.personal.privacy.ai', $row, summary: __('home.audit.'.($on ? 'ai_on' : 'ai_off'), [], 'bn'), changes: ['home_ai' => [$old, $on]], business: $row);
        });
    }
}
