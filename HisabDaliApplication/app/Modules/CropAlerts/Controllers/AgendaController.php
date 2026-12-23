<?php

namespace App\Modules\CropAlerts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CropAlerts\Support\Agenda;
use App\Modules\CropAlerts\Support\AlertSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M28.02 The work of the next 14 days with the weather beside it, on the screen and on paper (print=1). Added by hand (batch 25). */
class AgendaController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();

        return view($request->boolean('print') ? 'crop_alerts::agenda.print' : 'crop_alerts::agenda.index', Agenda::of($business) + ['today' => AlertSettings::today(), 'business' => $business]);
    }
}
