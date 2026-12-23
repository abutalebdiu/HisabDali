<?php

namespace App\Modules\SalonBills\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Pos\Support\PosSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonBills\Requests\SalonBillRequest;
use App\Modules\SalonBills\Support\BillForm;
use App\Modules\SalonBills\Support\Bills;
use App\Modules\SalonPackages\Controllers\Concerns\SaysNo;
use App\Modules\SalonPackages\Support\Packages;
use App\Modules\SalonServices\Support\Staff;
use App\Modules\Vouchers\Requests\VoucherReverseRequest;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M42.03 Bills of a salon: the day's list, a new one (of a visit or without), one bill, its receipt, undoing it. Added by hand (batch 26). */
class SalonBillController extends Controller
{
    use SaysNo;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $given = is_string($request->query('day')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query('day')) === 1 && strtotime($request->query('day')) !== false ? $request->query('day') : $today;
        $day = min($given, $today);
        $words = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $like = '%'.addcslashes(mb_strtolower((string) \App\Support\BanglaInput::digits($words)), '\\%_').'%';
        $plain = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';

        $bills = SalonBill::query()->with(['voucher', 'party:id,name', 'lines.staff'])
            ->when($words === '', fn ($q) => $q->where('day', $day), fn ($q) => $q->where(fn ($w) => $w->whereHas('voucher', fn ($v) => $v->whereRaw('lower(number) like ?', [$like]))->orWhereRaw('lower(customer_name) like ?', [$plain])->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$plain]))))
            ->orderByDesc('day')->orderByDesc('created_at')->paginate(40)->withQueryString();
        $sums = SalonBill::query()->standing()->where('day', $day)->selectRaw('count(*) as bills, coalesce(sum(total_paisa), 0) as total, coalesce(sum(package_paisa), 0) as package')->first();

        return view('salon_bills::index', ['bills' => $bills, 'day' => $day, 'today' => $today, 'words' => $words, 'sums' => $sums, 'nameless' => Bills::withoutBill($business)->count() + Bills::withoutStaff($business)->count()]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $pick = fn (string $name) => Str::isUuid($id = old($name === 'visit' ? 'appointment_id' : 'party_id', $request->query($name))) ? (string) $id : null;
        $visit = ($id = $pick('visit')) === null ? null : Appointment::query()->with(['party', 'lines'])->find($id);

        if ($visit?->isBilled()) {
            return redirect()->route('panel.salon_bills.show', $visit->salon_bill_id);
        }

        $party = ($id = $pick('party')) === null ? null : Party::query()->where('status', Party::ACTIVE)->find($id);
        $term = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);

        return view('salon_bills::create', BillForm::data($business, $visit, $party, (string) $request->user()->getKey()) + [
            'q' => $term, 'found' => $term === '' ? null : BillForm::found($business, $term), 'key' => (string) old('form_key', Str::uuid()), 'look' => session('salon_look'),
        ]);
    }

    public function store(SalonBillRequest $request): RedirectResponse
    {
        $data = $request->details();
        $userId = (string) $request->user()->getKey();

        return $this->trying(function () use ($request, $data, $userId) {
            if ($request->looking()) {
                return back()->withInput()->with('salon_look', BillForm::figures(Bills::preview(CurrentBusiness::get(), $data, $userId)));
            }

            $bill = Bills::create(CurrentBusiness::get(), $data, $userId);
            $words = __('salon_bills.done.created', ['number' => Display::digits($bill->number()), 'total' => Money::show($bill->total_paisa)]).($bill->change_paisa > 0 ? ' '.__('pos.change_line', ['change' => Money::show($bill->change_paisa)]) : '');

            return redirect()->route('panel.salon_bills.show', $bill)->with('success', $words);
        }, ['items' => 'services']);
    }

    public function show(SalonBill $salonBill): View
    {
        $business = CurrentBusiness::get();

        return view('salon_bills::show', [
            'bill' => $salonBill->load(['voucher.lines.account', 'packageVoucher', 'party', 'outlet', 'cardTerm.card', 'creator:id,name', 'lines.staff', 'lines.package', 'lines.unit']),
            'staff' => Staff::all($business)->mapWithKeys(fn ($s) => [(string) $s->getKey() => $s->name])->all(), 'block' => $salonBill->voucher === null ? null : VoucherAccess::reverseBlock($salonBill->voucher),
        ]);
    }

    /** Small print; who did it only when asked for (staff=1). */
    public function receipt(Request $request, SalonBill $salonBill): View
    {
        $business = CurrentBusiness::get();
        $paper = in_array($request->query('paper'), PosSettings::papers(), true) ? (string) $request->query('paper') : ($salonBill->outlet?->receipt_paper ?: (string) PosSettings::get('default_paper'));
        $layout = PrintLayout::for($business, 'receipt', $salonBill->outlet?->receipt_template_id, $paper);

        return view('salon_bills::receipt', [
            'layout' => $layout, 'title' => __('pos.receipt.title', [], $layout['language']), 'docNumber' => $salonBill->number(), 'docDate' => PrintLayout::num($layout, $salonBill->day->format('d-m-Y')),
            'bill' => $salonBill->load(['voucher.lines.account', 'party', 'creator:id,name', 'lines.staff', 'lines.package', 'lines.unit', 'cardTerm.card']), 'withStaff' => $request->boolean('staff'), 'paper' => $paper, 'papers' => PosSettings::papers(),
            'left' => $salonBill->party_id === null ? collect() : Packages::forParty($business, (string) $salonBill->party_id)->whereIn('id', $salonBill->lines->pluck('package_id')->filter()->unique()),
        ]);
    }

    public function reverse(VoucherReverseRequest $request, SalonBill $salonBill): RedirectResponse
    {
        if (($no = VoucherAccess::reverseBlock($salonBill->voucher)) !== null) {
            return back()->with('error', $no);
        }

        return $this->trying(function () use ($request, $salonBill) {
            Bills::reverse($salonBill, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.salon_bills.show', $salonBill)->with('success', __('salon_bills.done.reversed', ['number' => Display::digits($salonBill->number())]));
        });
    }
}
