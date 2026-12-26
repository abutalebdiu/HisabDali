<?php

namespace App\Modules\CarePlans\Support;

use App\Models\Business;
use App\Modules\Reports\Support\ModuleSwitch;

/**
 * M57.03, M58.04 Drafts of a plan, out of two public pages (looked up on 25
 * December 2026). They only fill the form: nothing is saved until the farmer
 * presses, and the page says to check it with the vet or the hatchery. Ages
 * and intervals only, never an amount. Where the two pages differ, the shorter
 * interval stands here and the line says so.
 *
 *  - S1: livestock office of Rangpur Sadar (dls.rangpursadar.rangpur.gov.bd).
 *  - S2: Ministry of Fisheries and Livestock, vaccines made by the department,
 *    2014 (mofl.gov.bd/pages/news/69403162c4774958d7b43702).
 *
 * Added by hand (batch 35).
 */
final class CareDrafts
{
    public const S1 = 'dls.rangpursadar.rangpur.gov.bd';

    public const S2 = 'mofl.gov.bd/pages/news/69403162c4774958d7b43702';

    /** Birds that are kept for months. */
    private const LONG = [
        ['marek', 1, 'day', null, 'day'], ['bcrdv', 5, 'day', null, 'day'], ['gumboro', 10, 'day', null, 'day'], ['gumboro2', 17, 'day', null, 'day'], ['pox', 20, 'day', null, 'day'], ['bcrdv2', 21, 'day', null, 'day'],
        ['typhoid', 6, 'week', null, 'day'], ['rdv', 2, 'month', 6, 'month'], ['cholera', 2, 'month', 6, 'month'], ['typhoid2', 10, 'week', 6, 'month'],
    ];

    /** key => [used_for, sources, lines: key of the words, at_age, at_unit, every, every_unit] */
    private const ALL = [
        'broiler' => ['broiler', ['s1'], [['marek', 1, 'day', null, 'day'], ['bcrdv', 5, 'day', null, 'day'], ['gumboro', 10, 'day', null, 'day'], ['gumboro2', 17, 'day', null, 'day'], ['pox', 20, 'day', null, 'day'], ['bcrdv2', 21, 'day', null, 'day']]],
        'layer' => ['layer', ['s1'], self::LONG],
        'sonali' => ['sonali', ['s1'], self::LONG],
        'duck' => ['duck', ['s1'], [['plague', 3, 'week', 6, 'month'], ['duck_cholera', 2, 'month', 6, 'month']]],
        'cow' => ['cow', ['s1', 's2'], [['fmd', 4, 'month', 4, 'month'], ['anthrax', 6, 'month', 12, 'month'], ['badla', 6, 'month', 6, 'month'], ['galafula', 6, 'month', 6, 'month']]],
        'calf' => ['calf', ['s1', 's2'], [['fmd', 4, 'month', 4, 'month'], ['anthrax', 6, 'month', 12, 'month'], ['badla', 6, 'month', 6, 'month'], ['galafula', 6, 'month', 6, 'month']]],
    ];

    /** Drafts for what this business keeps. @return array<string, string> key => name */
    public static function names(Business $business): array
    {
        $out = [];

        foreach (self::ALL as $key => [$for]) {
            (in_array($for, ['cow', 'calf'], true) ? ModuleSwitch::on($business, 'M58') || ModuleSwitch::on($business, 'M59') : ModuleSwitch::on($business, 'M57')) && $out[$key] = (string) __('care_plans.drafts.names.'.$key);
        }

        return $out;
    }

    /** What the form starts with, or null. @return array{name: string, used_for: string, source: string, steps: list<array<string, mixed>>}|null */
    public static function get(string $key): ?array
    {
        if (! isset(self::ALL[$key])) {
            return null;
        }

        [$for, $sources, $lines] = self::ALL[$key];

        return [
            'name' => (string) __('care_plans.drafts.names.'.$key), 'used_for' => $for,
            'source' => implode(' ', array_map(fn (string $s) => (string) __('care_plans.drafts.sources.'.$s, ['url' => $s === 's1' ? self::S1 : self::S2]), $sources)).' '.__('care_plans.drafts.looked'),
            'steps' => array_map(fn (array $l) => [
                'kind' => 'vaccine', 'name' => (string) __('care_plans.drafts.lines.'.$l[0].'.0'), 'at_age' => $l[1], 'at_unit' => $l[2], 'every' => $l[3], 'every_unit' => $l[4], 'how' => null, 'remind_days' => CareSettings::get('remind_days'), 'note' => ((string) __('care_plans.drafts.lines.'.$l[0].'.1')) ?: null,
            ], $lines),
        ];
    }
}
