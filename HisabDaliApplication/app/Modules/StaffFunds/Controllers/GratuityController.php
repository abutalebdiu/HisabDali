<?php

namespace App\Modules\StaffFunds\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Hr\Support\Employees;
use App\Modules\StaffFunds\Controllers\Concerns\SaysNo;
use App\Modules\StaffFunds\Requests\FundMoneyRequest;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Modules\StaffFunds\Support\Gratuity;
use App\Modules\StaffMoney\Support\SalaryLook;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M79.10 Gratuity: what each would be due on a day, and setting it aside. Added by hand (batch 26). */
class GratuityController extends Controller
{
    use SaysNo;

    public function index(Request $request): View
    {
        SalaryLook::list('staff_funds');
        $business = CurrentBusiness::get();
        $today = Employees::today();
        $day = is_string($request->query('day')) ? (string) BanglaInput::digits($request->query('day')) : '';
        $day = preg_match('/^20\d{2}-\d{2}-\d{2}$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) && $day <= $today ? $day : $today;
        $set = FundSettings::of($business);

        return view($request->boolean('print') ? 'staff_funds::gratuity.print' : 'staff_funds::gratuity.index', [
            'business' => $business, 'set' => $set, 'on' => (int) $set['gratuity_on'] === 1, 'day' => $day, 'today' => $today, 'rows' => Gratuity::everybody($business, $day),
            'vouchers' => Voucher::query()->where('voucher_type', 'gratuity_set')->orderByDesc('voucher_date')->orderByDesc('number')->limit(12)->get(['id', 'number', 'voucher_date', 'total_paisa', 'status']),
        ]);
    }

    public function store(FundMoneyRequest $request): RedirectResponse
    {
        $some = array_map('strval', (array) $request->validated('some', []));

        return $this->step(route('panel.staff_funds.gratuity.index'), fn () => Gratuity::setAside(CurrentBusiness::get(), $request->day(), $some === [] ? null : $some, $request->note(), (string) $request->user()->getKey()), __('staff_funds.done.set_aside'));
    }
}
