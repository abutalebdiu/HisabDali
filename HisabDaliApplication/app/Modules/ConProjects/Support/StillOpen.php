<?php

namespace App\Modules\ConProjects\Support;

use App\Modules\ConProjects\Models\ConProject;
use App\Modules\Ledger\Support\Money;

/**
 * M45.01 What is not settled yet in a project, asked before it is closed or
 * cancelled: money the client still owes, retention and security not back,
 * an advance not worked off, goods on the site, wages owed, advances of
 * workers not worked off. The other parts
 * of M45 count it themselves. Added by hand (batch 28).
 */
final class StillOpen
{
    /** @return array<string, int> kind => paisa, only what is not nothing */
    public static function of(ConProject $project): array
    {
        $bills = self::figures('ConBills\\Support\\Bills', $project);
        $materials = self::figures('ConMaterials\\Support\\Materials', $project);
        $wages = self::figures('ConLabour\\Support\\Wages', $project);
        $advances = self::figures('ConLabour\\Support\\WorkerAdvances', $project);

        return array_filter([
            'due' => (int) ($bills['due'] ?? 0), 'retention' => (int) ($bills['retention'] ?? 0), 'security' => (int) ($bills['security'] ?? 0), 'advance' => (int) ($bills['advance_left'] ?? 0),
            'stock' => (int) ($materials['on_site'] ?? 0), 'wages' => (int) ($wages['owed'] ?? 0), 'labour_advance' => (int) ($advances['advance'] ?? 0),
        ]);
    }

    /** In words: "ক্লায়েন্টের কাছে পাওনা: ৳৫,০০০"; without sums for who may not see money. @return list<string> */
    public static function lines(ConProject $project, bool $sums = true): array
    {
        $out = [];

        foreach (self::of($project) as $kind => $paisa) {
            $out[] = __('con_projects.still.'.$kind).($sums ? ': '.Money::show($paisa) : '');
        }

        return $out;
    }

    /** @return array<string, int> */
    public static function figures(string $class, ConProject $project): array
    {
        $class = 'App\\Modules\\'.$class;

        return method_exists($class, 'figures') ? (array) $class::figures($project) : [];
    }
}
