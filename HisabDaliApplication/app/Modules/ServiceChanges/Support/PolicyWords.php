<?php

namespace App\Modules\ServiceChanges\Support;

use App\Modules\Ledger\Support\Money;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceMembers\Support\MemberSettings;
use App\Modules\ServiceWarranty\Support\WarrantyRules;
use App\Support\Display;

/**
 * M81.14 What /services/policy says: only what is true with the settings of
 * today, so a fee stands there only while it is on. The words are lang
 * service_policy. Added by hand (batch 23).
 */
final class PolicyWords
{
    /** The fee of the buyer on the bill, for the booking form; null while there is none. */
    public static function buyerFee(): ?string
    {
        $paisa = ServiceSettings::get('buyer_fee_on') ? (int) ServiceSettings::get('buyer_fee_paisa') : 0;

        return $paisa > 0 ? (string) __('service_policy.price.fee', ['fee' => Money::show($paisa)]) : null;
    }

    /** @return list<array{title: string, lines: list<string>}> */
    public static function parts(): array
    {
        $get = ServiceSettings::get(...);
        $paisa = fn (string $switch, string $key) => $get($switch) ? max(0, (int) $get($key)) : 0;
        $cancel = $paisa('cancel_fee_on', 'cancel_paisa');
        $fee = $paisa('buyer_fee_on', 'buyer_fee_paisa');
        $online = $get('online_on') && Gateways::forOrder() !== [];
        $fill = array_map(Display::number(...), [
            'minutes' => (int) $get('confirm_minutes'), 'days' => (int) $get('warranty_days'), 'from' => (int) BookingRules::get('answer_from'), 'to' => (int) BookingRules::get('answer_to') % 12 ?: 12, 'months' => (int) BookingRules::get('photos_months'),
            'rate_days' => (int) $get('rating_days'), 'rate_from' => (int) $get('rating_shown_from'), 'falls' => (int) $get('calloff_free'), 'absent' => (int) $get('buyer_marks_max'), 'absent_days' => (int) $get('buyer_marks_days'),
            'free' => (int) $get('cancel_free_hours'), 'moves' => (int) $get('moves_max'), 'before' => (int) $get('moves_hours'), 'hours' => (int) $get('complaint_hours'), 'claim' => WarrantyRules::hours(), 'claims' => WarrantyRules::most(), 'again' => WarrantyRules::get('after_visit_days'), 'comp_days' => (int) $get('comp_days'), 'keep' => max(7, (int) $get('warranty_days')),
        ]) + ['cancel' => Money::show($cancel), 'fee' => Money::show($fee), 'most' => Money::show((int) $get('comp_max_paisa')), 'percent' => Display::number(rtrim(rtrim(number_format((float) $get('comp_percent'), 2, '.', ''), '0'), '.'))];

        // Each part with the lines that hold now.
        $parts = [
            'who' => ['independent', 'looked', 'mark', $get('police_rule') === 'required' ? 'police_needed' : 'police_mark'],
            'booking' => ['account', 'answer', 'other', 'firm'],
            'work' => $get('codes_on') ? ['way', 'code_start', 'code_end', 'no_show'] : ['way', 'no_code', 'no_show'],
            'price' => ['own', 'quote', $get('visit_in_quote') ? 'visit_out' : 'visit_on_top', 'extra', 'parts', $fee > 0 ? 'fee' : 'no_fee', MemberSettings::selling() ? 'members' : null],
            'paying' => [$online ? 'online' : 'direct', 'after', 'receipt', $get('commission_on') || $get('job_fee_on') || $get('monthly_fee_on') ? 'commission' : null],
            'cancelling' => ['before_yes', $cancel > 0 ? 'fee' : 'free', $cancel > 0 ? 'never' : null, $cancel > 0 ? 'owed' : null, 'begun', 'provider'],
            'moving' => (int) $get('moves_max') > 0 ? ['at_once', 'agree', 'often', 'asks'] : ['off', 'asks'],
            'warranty' => ['days', 'whose', 'again', 'extra', 'passed_on', 'after', $get('comp_on') ? 'comp' : 'no_comp'],
            'goods' => ['list', 'fixed', 'sign', 'end'],
            // M81.12 (batch 24)
            'ratings' => ['both', 'blind', 'shown', 'hidden', $get('calloff_do') === 'nothing' ? null : ($get('calloff_do') === 'pause' ? 'falls' : 'falls_words'), 'buyer'],
            'complaints' => ['where', 'hours'],
            'data' => ['first', 'then', 'after', 'photos'],
        ];
        $out = [];

        foreach ($parts as $part => $lines) {
            $out[] = ['title' => (string) __('service_policy.'.$part.'.title'), 'lines' => array_map(fn (string $line) => (string) __('service_policy.'.$part.'.'.$line, $fill), array_values(array_filter($lines)))];
        }

        return $out;
    }
}
