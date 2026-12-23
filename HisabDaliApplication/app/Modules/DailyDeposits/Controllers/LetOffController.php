<?php

namespace App\Modules\DailyDeposits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DailyDeposits\Models\DailyLetOff;
use App\Modules\DailyDeposits\Requests\LetOffRequest;
use App\Modules\DailyDeposits\Requests\ReverseRequest;
use App\Modules\DailyDeposits\Support\DailyException;
use App\Modules\DailyDeposits\Support\Deposits;
use App\Modules\DailyDeposits\Support\LetOffs;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;

/** M38.04 Letting a driver off, giving a due up, and taking either back. Added by hand (batch 22). */
class LetOffController extends Controller
{
    /** Boxes of this form, which stands on one page with the one for old money. */
    private const BOXES = ['day' => 'let_day', 'late_reason' => 'let_late', 'amount' => 'let_amount'];

    public function store(LetOffRequest $request, Driver $driver): RedirectResponse
    {
        try {
            $let = LetOffs::give(CurrentBusiness::get(), $driver->party, $request->values(), (string) $request->user()->getKey(), VoucherAccess::isOwner());
        } catch (DailyException|VoucherException|PostingException $e) {
            $field = $e instanceof DailyException ? $e->field : 'let_amount';

            return redirect()->to(route('panel.daily_deposits.driver', $driver).'#let-off')->withInput()->withErrors([self::BOXES[$field] ?? $field => Deposits::words($e)]);
        }

        return redirect()->route('panel.daily_deposits.driver', [$driver, 'month' => $let->day->format('Y-m')])
            ->with('success', $let->wasRecentlyCreated ? __('daily_arrears.done.'.$let->kind, ['name' => $driver->displayName(), 'amount' => Money::show($let->amount_paisa)]) : __('daily_arrears.done.before'));
    }

    public function reverse(ReverseRequest $request, DailyLetOff $letOff): RedirectResponse
    {
        abort_unless(Access::allows('transport.collection.'.$letOff->kind.'.create'), 403);

        if (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner()) {
            return back()->with('error', __('vouchers.owner_must_reverse'));
        }

        try {
            LetOffs::reverse(CurrentBusiness::get(), $letOff, (string) $request->validated('reason'), (string) $request->user()->getKey());
        } catch (DailyException|VoucherException|PostingException $e) {
            return back()->withInput()->withErrors(['reason' => Deposits::words($e)]);
        }

        return back()->with('success', __('daily_arrears.done.reversed'));
    }
}
