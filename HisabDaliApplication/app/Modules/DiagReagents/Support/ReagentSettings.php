<?php

namespace App\Modules\DiagReagents\Support;

use App\Models\Business;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** M77.04 How the use of reagents is written when papers are ready (businesses.settings "diag_reagents"; asks at the start), and the fixed limits (config hisabdali.diag_reagents over these). Added by hand (batch 45). */
final class ReagentSettings
{
    /** ask first, by itself, not at all */
    public const MODES = ['ask', 'auto', 'off'];

    /** The cost of what is used for tests. */
    public const ACCOUNT = '5949';

    private const FIXED = [
        // Items one test can use up, and rows of the form at the start; rows of a use by hand.
        'recipe_max' => 12, 'recipe_rows' => 4, 'hand_rows' => 3, 'qty_max' => 100000, 'items_max' => 300, 'per_page' => 25,
        // A use that was not asked about yet can be settled with others in one press: so many at once.
        'confirm_max' => 200,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.diag_reagents.'.$key) ?? self::FIXED[$key] ?? null;
    }

    public static function mode(Business $business): string
    {
        $mode = (string) ((($business->settings ?? [])['diag_reagents'] ?? [])['use'] ?? 'ask');

        return in_array($mode, self::MODES, true) && ModuleSwitch::on($business, 'M09') ? $mode : 'off';
    }

    public static function save(Business $business, string $mode): void
    {
        DB::transaction(function () use ($business, $mode) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::mode($row);
            $row->forceFill(['settings' => ['diag_reagents' => ['use' => $mode]] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare(['use' => $old], ['use' => $mode]);
            $changes === [] || Audit::record('health.diagnostic.reagent.settings', $row, summary: __('diag_reagents.audit.mode', [], 'bn'), changes: $changes, business: $row);
        });
    }

    /** What things cost is for those who may see income and costs of the centre. */
    public static function seesMoney(): bool
    {
        return Access::allows('health.diagnostic.income.view');
    }
}
