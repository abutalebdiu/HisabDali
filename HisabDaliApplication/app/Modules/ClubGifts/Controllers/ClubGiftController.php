<?php

namespace App\Modules\ClubGifts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Requests\GiftRequest;
use App\Modules\ClubGifts\Support\GiftList;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\ClubGifts\Support\Grants;
use App\Modules\ClubPeople\Controllers\ClubPages;
use App\Modules\ClubPeople\Support\ClubSettings;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\Funds\Support\Funds;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M51.02 Money given to a club: the list, one entry of any kind of the country, the receipt, taking back. Added by hand (batch 31). */
class ClubGiftController extends Controller
{
    use ClubPages;

    public function index(Request $request): View
    {
        $business = self::business();
        $today = CarbonImmutable::parse(ClubSettings::today());
        $words = self::words($request);
        $kind = self::oneOf($request, 'kind', array_keys(ClubGift::ACCOUNTS));
        $project = is_string($request->query('project')) && Str::isUuid($request->query('project')) ? (string) $request->query('project') : null;

        return view('club_gifts::index', [
            'rows' => GiftList::query($business, $kind, $words, $project)->paginate((int) ClubSettings::get('per_page'))->withQueryString(), 'words' => $words, 'kind' => $kind, 'project' => $project, 'projectName' => GiftList::projectName($project),
            'month' => Gifts::figures($business, $today->startOfMonth()->toDateString(), $today->toDateString()), 'today' => $today, 'reports' => Grants::reportsDue($business)->with('party')->limit(5)->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $business = self::business();
        $kind = self::oneOf($request, 'kind', ClubGift::GIVEN, ClubGift::DONATION);
        $words = self::words($request);
        $asked = $request->query('party');
        $party = (string) old('party_id', is_string($asked) ? $asked : '');
        $kinds = array_values(array_filter(People::KINDS, fn (string $k) => Access::allows('community.club.'.$k.'.view')));
        $givers = Gifts::givers($business, $kinds, $words, self::mobiles(), $party === '' ? null : $party, 'here');
        $grant = is_string($request->query('grant')) ? $request->query('grant') : null;
        $set = ClubSettings::of($business);

        return view('club_gifts::gift', [
            // One hit is the one that was looked for.
            'givers' => $givers, 'party' => $party === '' && $words !== '' && count($givers) === 1 ? (string) array_key_first($givers) : $party, 'words' => $words, 'kind' => $grant === null ? $kind : ClubGift::GRANT,
            'grants' => Grants::options($business, false, $grant), 'grant' => (string) $grant, 'accounts' => Gifts::accounts($business), 'project' => is_string($request->query('project')) ? $request->query('project') : '',
            'projects' => Works::options($business, Works::PROGRAM), 'funds' => Funds::options($business), 'amount' => $kind === ClubGift::ADMISSION ? $set['fee_paisa'] : null, 'today' => ClubSettings::today(), 'key' => (string) old('form_key', Str::uuid()),
        ]);
    }

    public function store(GiftRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $gift = Gifts::take(self::business(), $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.club_gifts.show', $gift)->with('success', __('club_gifts.done.taken'));
        }, ['voucher_date' => 'day']);
    }

    public function show(ClubGift $gift): View
    {
        $gift->load(['voucher.party', 'voucher.lines.account', 'creator:id,name', 'grant']);

        return view('club_gifts::show', [
            'g' => $gift, 'v' => $gift->voucher, 'papers' => ClubSettings::get('papers'), 'text' => GiftList::thanks(self::business(), $gift), 'project' => GiftList::projectName($gift->voucher->operation_id),
            'fund' => $gift->voucher->fund_id === null ? null : Funds::name($gift->voucher->fund_id), 'nameless' => People::row($gift->voucher->party)->nameless, 'blocked' => VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner() ? __('vouchers.owner_must_reverse') : null, 'reason' => VoucherSettings::range('reason'),
        ]);
    }

    /** The small slip or half a sheet. */
    public function receipt(Request $request, ClubGift $gift): View
    {
        $papers = (array) ClubSettings::get('papers');
        $paper = self::oneOf($request, 'paper', $papers, $papers[0]);
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);
        $lang = $layout['language'];
        $gift->load(['voucher.party', 'creator:id,name']);

        return view('club_gifts::receipt', [
            'layout' => $layout, 'lang' => $lang, 'title' => __('club_gifts.receipt.title', [], $lang), 'docNumber' => (string) $gift->voucher->number, 'docDate' => $gift->voucher->voucher_date->format('d/m/Y'),
            'g' => $gift, 'v' => $gift->voucher, 'project' => GiftList::projectName($gift->voucher->operation_id), 'paper' => $paper, 'papers' => $papers,
        ]);
    }

    /** The receipts of one collecting sheet, one after the other. */
    public function receipts(string $sheet): View
    {
        $business = self::business();
        $rows = Gifts::rows($business)->where('sheet_key', $sheet)->with(['voucher.party', 'creator:id,name'])->orderBy('created_at')->orderBy('id')->get();
        abort_if($rows->isEmpty(), 404);
        $layout = PrintLayout::for($business, 'receipt', null, 'a4');

        return view('club_gifts::receipts', ['layout' => ['show_signature' => false] + $layout, 'lang' => $layout['language'], 'title' => __('club_gifts.receipt.many_title', [], $layout['language']), 'docNumber' => '', 'docDate' => $rows->first()->voucher->voucher_date->format('d/m/Y'), 'rows' => $rows]);
    }

    public function reverse(Request $request, ClubGift $gift): RedirectResponse
    {
        [$min, $max] = VoucherSettings::range('reason');
        $request->merge(['reason' => BanglaInput::text($request->input('reason'))]);
        $data = $request->validate(['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]], attributes: (array) __('club_gifts.fields'));

        return $this->trying(function () use ($request, $gift, $data) {
            VoucherAccess::assertMayTakeBack();
            Gifts::reverse($gift->load('voucher'), $data['reason'], (string) $request->user()->getKey());

            return redirect()->route('panel.club_gifts.show', $gift)->with('success', __('club_gifts.done.reversed'));
        }, ['fund_id' => 'reason']);
    }
}
