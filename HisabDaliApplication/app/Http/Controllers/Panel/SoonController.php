<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Support\Access\CurrentBusiness;
use App\Support\Panel\PanelMenu;
use Illuminate\View\View;

/** A menu whose pages come in a later step: says so instead of a broken link. */
class SoonController extends Controller
{
    public function __invoke(string $menu): View
    {
        $label = PanelMenu::find(CurrentBusiness::get(), $menu);

        abort_if($label === null, 404);

        return view('panel.soon', ['label' => $label]);
    }
}
