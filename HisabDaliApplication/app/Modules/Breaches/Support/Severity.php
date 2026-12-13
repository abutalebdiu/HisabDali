<?php

namespace App\Modules\Breaches\Support;

/**
 * M26.08 Suggested severity (BR-M26.08-02 [PROPOSED]). Added by hand. The
 * admin may choose another; the suggestion is shown beside the field and
 * kept in the triage event.
 */
final class Severity
{
    /** Highest first. */
    public const RANK = ['secrets', 'sensitive_personal', 'personal', 'business_confidential'];

    /** @param  list<string>  $categories */
    public static function suggest(array $categories, string $exposure, ?int $people): ?string
    {
        $top = null;

        foreach (self::RANK as $category) {
            if (in_array($category, $categories, true)) {
                $top = $category;
                break;
            }
        }

        if ($top === null) {
            return null;
        }

        $confirmed = $exposure === 'confirmed';
        $people ??= 0;
        $column = match (true) {
            $people > 1000 => 'many',
            $people > 10 => 'some',
            $confirmed => 'few_confirmed',
            default => 'few_possible',
        };

        return match ($top) {
            'secrets' => $column === 'few_possible' ? 'high' : 'critical',
            'sensitive_personal' => match ($column) {
                'few_possible' => 'medium',
                'few_confirmed' => 'high',
                'some' => $confirmed ? 'critical' : 'high',
                default => 'critical',
            },
            'personal' => match ($column) {
                'few_possible' => 'low',
                'few_confirmed' => 'medium',
                'some' => $confirmed ? 'high' : 'medium',
                default => 'high',
            },
            default => match ($column) {
                'few_possible' => 'low',
                'many' => 'high',
                default => 'medium',
            },
        };
    }
}
