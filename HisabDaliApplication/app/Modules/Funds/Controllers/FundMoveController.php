<?php

namespace App\Modules\Funds\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Funds\Requests\FundMoveRequest;
use App\Modules\Funds\Support\FundMoves;
use App\Modules\Funds\Support\Funds;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M48.05 Money from one fund to another (/panel/funds/move), and what was moved. Added by hand (batch 30). */
class FundMoveController extends Controller
{
    use SaysNo;

    public function create(Request $request): View
    {
        $business = self::business();
        $pick = fn (string $key) => is_string($request->query($key)) && Str::isUuid($request->query($key)) ? (string) $request->query($key) : null;

        return view('funds::move', [
            'funds' => Funds::active($business), 'money' => Funds::moneys((string) $business->getKey()), 'from' => $pick('from'), 'to' => $pick('to'), 'today' => now('Asia/Dhaka')->toDateString(), 'key' => (string) old('form_key', Str::uuid()),
            'last' => Voucher::query()->where('voucher_type', 'fund_move')->orderByDesc('voucher_date')->orderByDesc('created_at')->limit(20)->get(), 'names' => Funds::names($business),
        ]);
    }

    public function store(FundMoveRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $voucher = FundMoves::move(self::business(), $request->fund('from_fund'), $request->fund('to_fund'), $request->paisa(), (string) $request->validated('day'), (string) $request->validated('why'), (string) $request->user()->getKey(), (string) $request->validated('form_key'));

            return redirect()->route('panel.funds.index')->with('success', Funds::say('done.moved', ['number' => $voucher->number]));
        }, ['voucher_date' => 'day'], 'day');
    }

    public function undo(Request $request, Voucher $voucher): RedirectResponse
    {
        abort_unless($voucher->voucher_type === 'fund_move', 404);
        $request->merge(['why' => BanglaInput::text($request->input('why'))]);

        return $this->trying(function () use ($request, $voucher) {
            VoucherAccess::assertMayTakeBack();
            Vouchers::reverse($voucher, (string) $request->input('why'), (string) $request->user()->getKey());

            return redirect()->route('panel.funds.move')->with('success', Funds::say('done.undone'));
        }, ['reason' => 'undo', 'fund_id' => 'undo'], 'undo');
    }
}
