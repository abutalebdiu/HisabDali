<?php

namespace App\Modules\MyTasks\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Reports\Support\ReportAccess;

/** M56.03 What the to-do list gives to the page of today (/panel/my_day): open work up to a day, late ones too, only for whoever may see it. Added by hand (batch 34). */
final class Today
{
    /** @return list<array{day: string, time: ?string, title: string, url: string, late: bool, kind: string, task: string, regular: bool, important: bool}> */
    public static function rows(Business $b, User $u, string $until): array
    {
        if (! ReportAccess::holds($b, $u, 'home.assistant.task.view')) {
            return [];
        }

        return array_map(fn (array $r) => ['day' => (string) $r['day'], 'time' => $r['time'], 'title' => $r['title'], 'url' => route('panel.my_tasks.show', $r['task']), 'late' => $r['late'], 'kind' => 'task',
            'task' => (string) $r['task']->getKey(), 'regular' => $r['regular'], 'important' => $r['important']], Board::open($b, $until));
    }
}
