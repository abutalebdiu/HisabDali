<?php

namespace App\Modules\SalonBills\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\SalonBills\Models\SalonBillLine;
use App\Modules\SalonBills\Support\Bills;
use App\Modules\SalonPackages\Controllers\Concerns\SaysNo;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Support\Staff;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M42.03 "Nobody's name is on it": services sold at the plain counter, and lines of bills without staff. Added by hand (batch 26). */
class SalonBillStaffController extends Controller
{
    use SaysNo;

    public function index(): View
    {
        $business = CurrentBusiness::get();
        $sales = Bills::withoutBill($business)->with(['party:id,name', 'lines' => fn ($q) => $q->where('line_kind', 'item')->orderBy('line_no')])->orderByDesc('voucher_date')->orderByDesc('created_at')->paginate(20);

        return view('salon_bills::staff', [
            'sales' => $sales, 'services' => SalonService::query()->pluck('id', 'item_id')->all(), 'staff' => Staff::active($business)->mapWithKeys(fn ($s) => [(string) $s->getKey() => $s->name])->all(),
            'lines' => Bills::withoutStaff($business)->with('bill.voucher')->orderByDesc('created_at')->limit(50)->get(),
        ]);
    }

    public function adopt(Request $request, string $sale): RedirectResponse
    {
        $data = $request->validate(['staff' => ['required', 'array', 'max:100'], 'staff.*' => ['nullable', 'uuid']]);

        if (array_filter($data['staff']) === []) {
            return back()->with('error', __('salon_bills.errors.staff_pick'));
        }

        return $this->trying(function () use ($request, $data, $sale) {
            Bills::adopt(CurrentBusiness::get(), Voucher::query()->findOrFail($sale), $data['staff'], (string) $request->user()->getKey());

            return redirect()->route('panel.salon_bills.staff.index')->with('success', __('salon_bills.done.staff'));
        });
    }

    public function line(Request $request, SalonBillLine $line): RedirectResponse
    {
        $data = $request->validate(['staff_id' => ['nullable', 'uuid']]);

        return $this->trying(function () use ($line, $data) {
            Bills::setStaff($line, $data['staff_id'] ?? null);

            return back()->with('success', __('salon_bills.done.staff'));
        });
    }
}
