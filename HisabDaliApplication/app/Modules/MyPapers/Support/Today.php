<?php

namespace App\Modules\MyPapers\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Reports\Support\ReportAccess;

/** M56.02 Papers whose last day comes, or is over and not let be, for the page of today and the calendar. It only reads. Added by hand (batch 34). */
final class Today
{
    /** @return list<array{day: string, time: ?string, title: string, url: string, late: bool, kind: string}> */
    public static function rows(Business $b, User $u, string $until): array
    {
        if (! ReportAccess::holds($b, $u, 'home.assistant.paper.view')) {
            return [];
        }

        return Papers::all($b)->filter(fn (object $p) => $p->left !== null && $p->row->watch && $p->row->expires_on->toDateString() <= $until)->map(fn (object $p) => ['day' => $p->row->expires_on->toDateString(), 'time' => null,
            'title' => (string) __('my_papers.today.'.($p->left < 0 ? 'over' : 'last'), ['paper' => Papers::title($p)]), 'url' => route('panel.my_papers.show', $p->row), 'late' => $p->left < 0, 'kind' => 'paper'])->values()->all();
    }
}
