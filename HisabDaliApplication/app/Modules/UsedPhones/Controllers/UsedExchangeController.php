<?php

namespace App\Modules\UsedPhones\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Items\Models\Item;
use App\Modules\UsedPhones\Models\UsedPhone;
use App\Modules\UsedPhones\Requests\UsedPhoneRequest;
use App\Modules\UsedPhones\Support\Exchanges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M63.04 An old phone in and another one out, on one form, and all of it taken back at once. Written by hand: several vouchers in one step (batch 38). */
class UsedExchangeController extends Controller
{
    use PhoneShopPages;

    public function create(): View
    {
        return view('used_phones::exchange', UsedPhoneController::formData() + ['phone' => new UsedPhone, 'goods' => self::goods()]);
    }

    public function store(UsedPhoneRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $row = Exchanges::make(self::business(), $request->exchange(), (string) $request->user()->getKey(), $request->file('photo'));

            return redirect()->route('panel.used_phones.show', $row->used_phone_id)->with('success', __('used_phones.done.exchanged'));
        });
    }

    public function undo(Request $request, UsedPhone $usedPhone): RedirectResponse
    {
        $v = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:200']], [], (array) __('used_phones.fields'));

        return $this->doing(function () use ($request, $usedPhone, $v) {
            Exchanges::undo(self::business(), $usedPhone->exchange()->firstOrFail(), $v['reason'], (string) $request->user()->getKey());

            return redirect()->route('panel.used_phones.show', $usedPhone)->with('success', __('used_phones.done.exchange_undone'));
        });
    }

    /** Goods of the shop by name. @return array<string, string> */
    public static function goods(): array
    {
        return Item::query()->where('status', Item::ACTIVE)->orderBy('name')->limit(500)->pluck('name', 'id')->all();
    }
}
