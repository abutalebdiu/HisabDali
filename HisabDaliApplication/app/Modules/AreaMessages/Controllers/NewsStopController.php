<?php

namespace App\Modules\AreaMessages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AreaMessages\Support\NewsStops;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M22.05 A person switches HisabDali's news and offers off or on, from their notices. Added by hand (batch 18). */
class NewsStopController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $wants = $request->boolean('news');
        NewsStops::set($request->user(), $wants);
        $text = __('area_messages.person.'.($wants ? 'on' : 'off'));

        // The panel shows "success", the website "status".
        return back()->with('success', $text)->with('status', $text);
    }
}
