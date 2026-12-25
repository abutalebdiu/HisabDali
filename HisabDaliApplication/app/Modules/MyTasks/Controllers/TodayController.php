<?php

namespace App\Modules\MyTasks\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\MyTasks\Support\DayPage;
use App\Modules\MyTasks\Support\TaskSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M56 The page of today of a personal assistant: tasks, bills, papers and special days put together, each only for whoever may see it. Written by hand (batch 34): it has no table. */
class TodayController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('my_tasks::today', DayPage::of(CurrentBusiness::get(), $user) + [
            'greeting' => DayPage::greeting(TaskSettings::now()), 'may' => Access::allows('home.assistant.task.manage'), 'voice' => Access::allows('home.assistant.voice.use'),
        ]);
    }
}
