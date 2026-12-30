<?php

namespace App\Modules\Policies\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Policies\Support\PolicyPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M24.04 /policies/{type} and one version of it, for everybody (PG-W23, batch 49): only what is published or was (FR-M24.04-11). Written by hand. */
class PolicyPageController extends Controller
{
    public function show(string $type): View|RedirectResponse
    {
        if (in_array($type, PolicyPages::OWN_PAGES, true)) {
            return redirect()->to(PolicyPages::url($type));
        }

        return view('site.policy', PolicyPages::page($type) ?? abort(404));
    }

    public function version(string $type, string $version): View
    {
        return view('site.policy', PolicyPages::page($type, $version) ?? abort(404));
    }
}
