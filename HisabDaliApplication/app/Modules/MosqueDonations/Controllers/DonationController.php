<?php

namespace App\Modules\MosqueDonations\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\CashbookSettings;
use App\Modules\Funds\Support\Funds;
use App\Modules\MosqueDonations\Models\MosqueDonation;
use App\Modules\MosqueDonations\Requests\BoxRequest;
use App\Modules\MosqueDonations\Requests\GiftRequest;
use App\Modules\MosqueDonations\Support\DonationList;
use App\Modules\MosqueDonations\Support\Donations;
use App\Modules\MosqueDonations\Support\DonationSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M48.02 Gifts of money: the list, a gift of somebody, a counted box, the receipt, taking back. Added by hand (batch 30). */
class DonationController extends Controller
{
    use ForDonations;

    public function index(Request $request): View
    {
        $business = self::business();
        $today = CarbonImmutable::parse(DonationSettings::today());
        $words = self::words($request);
        $kind = is_string($request->query('kind')) && isset(MosqueDonation::ACCOUNTS[$request->query('kind')]) ? (string) $request->query('kind') : '';

        return view('mosque_donations::index', [
            'rows' => DonationList::query($business, $kind, $words)->paginate((int) DonationSettings::get('per_page'))->withQueryString(), 'words' => $words, 'kind' => $kind,
            'month' => Donations::figures($business, $today->startOfMonth()->toDateString(), $today->toDateString()), 'today' => $today, 'funds' => Funds::options($business) !== [],
        ]);
    }

    public function create(Request $request): View
    {
        $business = self::business();
        $kind = in_array($request->query('kind'), MosqueDonation::GIVEN, true) ? (string) $request->query('kind') : MosqueDonation::GIFT;
        $own = [];

        foreach ([MosqueDonation::ZAKAT, MosqueDonation::FITRA, MosqueDonation::ORPHAN] as $one) {
            $own[$one] = Donations::fundFor($business, $one);
        }

        return view('mosque_donations::gift', self::givers($request) + [
            'kind' => $kind, 'accounts' => Donations::accounts($business), 'funds' => Funds::options($business), 'own' => array_filter($own), 'projects' => Donations::projects($business), 'project' => (string) (is_string($request->query('project')) ? $request->query('project') : ''),
            'today' => DonationSettings::today(), 'key' => (string) old('form_key', Str::uuid()),
        ]);
    }

    public function store(GiftRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $row = Donations::take(self::business(), $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.mosque_donations.show', $row)->with('success', __('mosque_donations.done.taken'));
        }, ['voucher_date' => 'day']);
    }

    public function box(): View
    {
        $business = self::business();

        return view('mosque_donations::box', [
            'boxes' => DonationSettings::boxes($business), 'accounts' => Donations::accounts($business), 'funds' => Funds::options($business), 'friday' => DonationSettings::lastFriday(), 'values' => CashbookSettings::denominations(),
            'counters' => (int) DonationSettings::get('counters_max'), 'key' => (string) old('form_key', Str::uuid()), 'may' => Access::allows('community.mosque.donation.manage'),
            'last' => Donations::rows($business)->where('kind', MosqueDonation::BOX)->whereHas('voucher', fn ($q) => $q->where('status', 'posted'))->with('voucher')->latest()->limit(4)->get(),
        ]);
    }

    /** "হিসাব করো": the notes make the sum, for a phone without javascript. */
    public function count(Request $request): RedirectResponse
    {
        $notes = array_map(fn ($n) => is_scalar($n) ? (string) $n : '', (array) $request->input('notes'));

        return redirect()->route('panel.mosque_donations.box')->withInput(['amount' => Display::number(BoxRequest::sumOf($notes) ?: ''), 'notes' => $notes] + $request->except(['_token', 'amount', 'notes']));
    }

    public function storeBox(BoxRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $row = Donations::box(self::business(), $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.mosque_donations.show', $row)->with('success', __('mosque_donations.done.box'));
        }, ['voucher_date' => 'day']);
    }

    public function show(MosqueDonation $donation): View
    {
        $donation->load(['voucher.party', 'voucher.lines.account', 'creator:id,name']);

        return view('mosque_donations::show', [
            'd' => $donation, 'v' => $donation->voucher, 'papers' => DonationSettings::get('papers'), 'text' => DonationList::thanks(self::business(), $donation), 'project' => DonationList::projectName($donation->voucher->operation_id),
            'funds' => Funds::options(self::business(), $donation->voucher->fund_id) !== [], 'blocked' => VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner() ? __('vouchers.owner_must_reverse') : null, 'reason' => VoucherSettings::range('reason'),
        ]);
    }

    /** The small slip or half a sheet. */
    public function receipt(Request $request, MosqueDonation $donation): View
    {
        $papers = (array) DonationSettings::get('papers');
        $paper = in_array($request->query('paper'), $papers, true) ? (string) $request->query('paper') : $papers[0];
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);
        $lang = $layout['language'];
        $donation->load(['voucher.party', 'voucher.lines.account', 'creator:id,name']);

        return view('mosque_donations::receipt', [
            'layout' => $layout, 'lang' => $lang, 'title' => __('mosque_donations.receipt.'.($donation->kind === MosqueDonation::BOX ? 'box_title' : 'title'), [], $lang), 'docNumber' => (string) $donation->voucher->number, 'docDate' => $donation->voucher->voucher_date->format('d/m/Y'),
            'd' => $donation, 'v' => $donation->voucher, 'giver' => DonationList::giver($donation, $lang), 'project' => DonationList::projectName($donation->voucher->operation_id), 'paper' => $paper, 'papers' => $papers,
        ]);
    }

    public function reverse(Request $request, MosqueDonation $donation): RedirectResponse
    {
        [$min, $max] = VoucherSettings::range('reason');
        $request->merge(['reason' => BanglaInput::text($request->input('reason'))]);
        $data = $request->validate(['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]], attributes: (array) __('mosque_donations.fields'));

        return $this->trying(function () use ($request, $donation, $data) {
            VoucherAccess::assertMayTakeBack();
            Donations::reverse($donation->load('voucher'), $data['reason'], (string) $request->user()->getKey());

            return redirect()->route('panel.mosque_donations.show', $donation)->with('success', __('mosque_donations.done.reversed'));
        }, ['fund_id' => 'reason']);
    }

    public function settings(): View
    {
        return view('mosque_donations::settings', ['boxes' => DonationSettings::boxes(self::business()), 'most' => (int) DonationSettings::get('boxes_max')]);
    }

    /** One name on each line. */
    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate(['boxes' => ['nullable', 'string', 'max:2000']], attributes: (array) __('mosque_donations.fields'));
        $names = array_values(array_unique(array_filter(array_map(fn ($n) => mb_substr((string) BanglaInput::text($n), 0, 60), preg_split('/\R/u', (string) ($data['boxes'] ?? '')) ?: []), fn ($n) => $n !== '')));

        if (count($names) > (int) DonationSettings::get('boxes_max')) {
            return back()->withInput()->withErrors(['boxes' => __('mosque_donations.errors.boxes', ['n' => Display::number(DonationSettings::get('boxes_max'))])]);
        }

        DonationSettings::saveBoxes(self::business(), $names);

        return redirect()->route('panel.mosque_donations.box')->with('success', __('mosque_donations.done.boxes'));
    }
}
