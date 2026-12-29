<?php

namespace App\Modules\SchoolGifts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ClubGifts\Support\Gifts as MoneyIn;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Funds\Support\Funds;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\SchoolGifts\Models\SchoolGift;
use App\Modules\SchoolGifts\Requests\GiftRequest;
use App\Modules\SchoolGifts\Support\GiftList;
use App\Modules\SchoolGifts\Support\Gifts;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M73.05 Money given to a school or madrasa (/panel/school_gifts): the list, one entry, the receipt, taking back. Added by hand (batch 43). */
class SchoolGiftController extends Controller
{
    use GiftPages;

    public function index(Request $request): View
    {
        $business = self::business();
        $today = CarbonImmutable::parse(GiftList::today());
        $words = self::words($request);
        $kind = in_array($request->query('kind'), SchoolGift::KINDS, true) ? (string) $request->query('kind') : '';

        return view('school_gifts::index', ['rows' => GiftList::query($business, $kind, $words)->paginate(GiftList::PER_PAGE)->withQueryString(), 'words' => $words, 'kind' => $kind, 'today' => $today, 'names' => Funds::names($business),
            'month' => Gifts::figures($business, $today->startOfMonth()->toDateString(), $today->toDateString())]);
    }

    public function create(Request $request): View
    {
        $business = self::business();
        $fund = is_string($request->query('fund')) ? (string) $request->query('fund') : null;
        $kind = in_array($request->query('kind'), SchoolGift::KINDS, true) ? (string) $request->query('kind') : SchoolGift::GIFT;

        return view('school_gifts::gift', self::givers($request) + ['kind' => $kind, 'accounts' => MoneyIn::accounts($business), 'funds' => Funds::options($business), 'fund' => $fund, 'today' => GiftList::today(), 'key' => (string) old('form_key', Str::uuid())]);
    }

    public function store(GiftRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $gift = Gifts::take(self::business(), $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.school_gifts.show', $gift)->with('success', __('school_gifts.done.taken'));
        }, ['voucher_date' => 'day']);
    }

    public function show(SchoolGift $gift): View
    {
        $gift->load(['voucher.party', 'voucher.lines.account', 'creator:id,name']);
        $v = $gift->voucher;

        return view('school_gifts::show', ['g' => $gift, 'v' => $v, 'text' => GiftList::thanks(self::business(), $gift), 'fund' => $v->fund_id === null ? null : Funds::name($v->fund_id), 'account' => (string) $v->lines->first()?->account?->label(),
            'nameless' => People::row($v->party)->nameless, 'blocked' => VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner() ? __('vouchers.owner_must_reverse') : null, 'reason' => VoucherSettings::range('reason')]);
    }

    public function receipt(Request $request, SchoolGift $gift): View
    {
        $paper = self::paper($request);
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);
        $gift->load(['voucher.party', 'creator:id,name']);

        return view('school_gifts::receipt', ['layout' => $layout, 'lang' => $layout['language'], 'title' => __('school_gifts.receipt.title', [], $layout['language']), 'docNumber' => (string) $gift->voucher->number, 'docDate' => $gift->voucher->voucher_date->format('d/m/Y'),
            'g' => $gift, 'v' => $gift->voucher, 'fund' => $gift->voucher->fund_id === null ? null : Funds::name($gift->voucher->fund_id), 'paper' => $paper]);
    }

    public function reverse(Request $request, SchoolGift $gift): RedirectResponse
    {
        [$min, $max] = VoucherSettings::range('reason');
        $request->merge(['reason' => BanglaInput::text($request->input('reason'))]);
        $data = $request->validate(['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]], attributes: (array) __('school_gifts.fields'));

        return $this->trying(function () use ($request, $gift, $data) {
            VoucherAccess::assertMayTakeBack();
            Gifts::reverse($gift->load('voucher'), $data['reason'], (string) $request->user()->getKey());

            return redirect()->route('panel.school_gifts.show', $gift)->with('success', __('school_gifts.done.reversed'));
        }, ['fund_id' => 'reason']);
    }
}
