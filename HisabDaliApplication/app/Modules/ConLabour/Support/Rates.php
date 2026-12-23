<?php

namespace App\Modules\ConLabour\Support;

use App\Models\Business;
use App\Modules\ConLabour\Models\ConLabourRate;
use App\Modules\Labour\Models\Worker;
use App\Support\Audit\Audit;

/**
 * M45.03 The only writer of con_labour_rates: what a gang leader asks a day
 * for each trade, and what an hour of overtime of a worker costs. The daily
 * wage of a worker stays on his row of M07. Added by hand (batch 28).
 */
final class Rates
{
    public const OVERTIME = 'overtime';

    /** @param list<string> $partyIds @return array<string, array<string, int>> party => kind => paisa */
    public static function of(Business|string $business, array $partyIds): array
    {
        $out = [];

        foreach (ConLabourRate::query()->withoutGlobalScope('business')->where('business_id', $business instanceof Business ? $business->getKey() : $business)->whereIn('party_id', $partyIds)->get() as $row) {
            $out[(string) $row->party_id][(string) $row->kind] = (int) $row->rate_paisa;
        }

        return $out;
    }

    /** Null or 0 takes the rate away. Never the figure in the audit log. */
    public static function set(Worker $worker, string $kind, ?int $paisa, string $userId): void
    {
        $row = ConLabourRate::query()->withoutGlobalScope('business')->where(['business_id' => $worker->business_id, 'party_id' => $worker->party_id, 'kind' => $kind])->lockForUpdate()->first();

        if ((int) $row?->rate_paisa === (int) $paisa) {
            return;
        }

        if ((int) $paisa <= 0) {
            $row?->delete();
        } else {
            ($row ?? new ConLabourRate)->forceFill(['business_id' => $worker->business_id, 'party_id' => $worker->party_id, 'kind' => $kind, 'rate_paisa' => $paisa, 'updated_by' => $userId])->save();
        }

        Audit::record('service.contractor.labour.rate_changed', $worker, summary: __('con_labour.audit.rate', ['name' => $worker->name(), 'kind' => self::label($kind, 'bn')], 'bn'), business: (string) $worker->business_id);
    }

    public static function label(string $kind, ?string $locale = null): string
    {
        return $kind === self::OVERTIME ? (string) __('con_labour.overtime', [], $locale) : ConLabourSettings::tradeLabel($kind, $locale);
    }
}
