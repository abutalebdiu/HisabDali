<?php

namespace App\Modules\StaffFunds\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Support\Employees;
use App\Modules\StaffFunds\Models\StaffPfMember;
use App\Modules\StaffFunds\Models\StaffTaxRow;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Modules\StaffFunds\Support\PfBook;
use App\Modules\StaffFunds\Support\ServiceTime;
use App\Support\Access\CurrentBusiness;
use Illuminate\View\View;

/** M79.10 An employee's own provident fund and the tax kept from the own salary, with the own login; nobody else's. Added by hand (batch 26). */
class MyFundController extends Controller
{
    public function index(): View
    {
        $me = Employees::behind(CurrentBusiness::membership())?->load(['party', 'post', 'business']) ?? abort(404);
        $set = FundSettings::of($me->business);

        return view('staff_funds::mine.index', [
            'me' => $me, 'set' => $set, 'book' => PfBook::statement($me), 'member' => StaffPfMember::query()->where('employee_id', $me->getKey())->whereNull('until_on')->first(), 'percent' => FundSettings::vested($set, ServiceTime::years($me, Employees::today())),
            'taxes' => StaffTaxRow::query()->standing()->where('employee_id', $me->getKey())->where('tax_paisa', '>', 0)->orderByDesc('month')->limit(24)->get(['id', 'month', 'income_year', 'tax_paisa']),
        ]);
    }
}
