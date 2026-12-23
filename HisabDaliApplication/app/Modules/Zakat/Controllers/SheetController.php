<?php

namespace App\Modules\Zakat\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Modules\Vouchers\Controllers\TransferController;
use App\Modules\Zakat\Models\ZakatPayment;
use App\Modules\Zakat\Models\ZakatSheet;
use App\Modules\Zakat\Requests\SheetRequest;
use App\Modules\Zakat\Requests\StartRequest;
use App\Modules\Zakat\Support\Givings;
use App\Modules\Zakat\Support\Paper;
use App\Modules\Zakat\Support\Reminders;
use App\Modules\Zakat\Support\Sheets;
use App\Modules\Zakat\Support\ZakatException;
use App\Modules\Zakat\Support\ZakatMath;
use App\Modules\Zakat\Support\ZakatSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M13.19 The sheets of zakat of the open business and of the person who looks. Added by hand (batch 26). */
class SheetController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $user = $request->user();
        $lists = [];

        foreach ([ZakatSheet::BUSINESS, ZakatSheet::PERSONAL] as $kind) {
            $lists[$kind] = Sheets::list($business, $user, $kind);
        }

        $given = ZakatPayment::query()->with('voucher')->whereIn('series_id', array_map(fn (ZakatSheet $s) => $s->series_id, array_merge(...array_values($lists))))->get()->groupBy('series_id');
        $final = fn (array $sheets) => collect($sheets)->first(fn (ZakatSheet $s) => $s->isFinal());

        return view('zakat::sheets.index', [
            'business' => $business, 'today' => ZakatSettings::today(),
            'lists' => array_map(fn (array $sheets) => array_map(fn (ZakatSheet $s) => [
                'sheet' => $s, 'due' => $s->isFinal() ? $s->content()['result']['due'] ?? 0 : null, 'given' => Givings::sum($given->get($s->series_id, [])),
            ], $sheets), $lists),
            'reminders' => array_map(fn (string $kind) => [
                'kind' => $kind, 'row' => Reminders::of($user, $kind === ZakatSheet::BUSINESS ? $business : null),
                'offer' => max(Reminders::next(($last = $final($lists[$kind])) ? $last->on_day->toDateString() : ZakatSettings::today()), now('Asia/Dhaka')->addDay()->toDateString()),
            ], [ZakatSheet::BUSINESS, ZakatSheet::PERSONAL]),
        ]);
    }

    public function store(StartRequest $request): RedirectResponse
    {
        ['sheet' => $sheet, 'new' => $new] = Sheets::start(CurrentBusiness::get(), $request->user(), $request->validated('kind'), $request->validated('on_day'));

        return redirect()->route('panel.zakat.show', $sheet)->with('success', __($new ? 'zakat.done.started' : 'zakat.done.open_already'));
    }

    /** The form while it is worked on, the figures once it is finished; ?print=1 is the paper, ?export=xlsx the file. */
    public function show(Request $request, string $sheet): View|Response
    {
        $business = CurrentBusiness::get();
        $user = $request->user();
        $row = Sheets::find($business, $user, $sheet) ?? abort(404);
        $content = $row->content();
        $result = $content['result'] ?? ZakatMath::of($content);
        $payments = Givings::of($row);
        $whose = $row->isPersonal() ? (string) $user->name : (string) $business->name;
        // A business's file is for who may take reports away; one's own is always one's own.
        $may = $row->isPersonal() || Access::allows('core.report.report.export');

        if ($request->boolean('print')) {
            return view('zakat::sheets.print', ['sheet' => $row, 'content' => $content, 'result' => $result, 'payments' => $payments, 'whose' => $whose]);
        }

        if ($request->query('export') === 'xlsx') {
            abort_unless($may, 403);
            $row->isPersonal() || Audit::record('core.ledger.zakat.exported', $row, summary: __('zakat.audit.exported', ['day' => $row->on_day->format('d-m-Y'), 'no' => $row->version_no], 'bn'), business: $business);

            return Paper::excel($row, $content, $result, $payments, $whose, $user);
        }

        $versions = Sheets::versions($row);
        $edit = $row->isDraft() && Access::allows('core.ledger.zakat.manage');

        return view($edit ? 'zakat::sheets.edit' : 'zakat::sheets.show', [
            'sheet' => $row, 'content' => $content, 'result' => $result, 'payments' => $payments, 'given' => Givings::sum($payments), 'whose' => $whose, 'mayExport' => $may,
            'versions' => $versions, 'newest' => $versions[0]->is($row), 'near' => $row->isDraft() ? self::near($row) : null,
            'last' => $edit ? ['gold' => Sheets::lastPrice($user, 'gold', $row), 'silver' => Sheets::lastPrice($user, 'silver', $row)] : [],
            'sources' => Access::allows('core.ledger.zakat.pay') && Givings::fromBusiness($row) ? TransferController::paymentAccounts()->mapWithKeys(fn (Account $a) => [(string) $a->id => $a->label()])->all() : [],
            'formKey' => (string) Str::uuid(),
        ]);
    }

    public function update(SheetRequest $request, string $sheet): RedirectResponse
    {
        $row = Sheets::find(CurrentBusiness::get(), $request->user(), $sheet) ?? abort(404);

        try {
            Sheets::save($row, $request->content(), $request->user(), $request->finish());
        } catch (ZakatException $e) {
            return redirect()->route('panel.zakat.show', $row)->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        return redirect()->to(route('panel.zakat.show', $row).'#result')->with('success', __($request->finish() ? 'zakat.done.finished' : 'zakat.done.saved'));
    }

    public function reopen(Request $request, string $sheet): RedirectResponse
    {
        $row = Sheets::find(CurrentBusiness::get(), $request->user(), $sheet) ?? abort(404);

        try {
            $new = Sheets::reopen($row, $request->user());
        } catch (ZakatException $e) {
            return redirect()->route('panel.zakat.show', $row)->with('error', $e->userMessage());
        }

        return redirect()->route('panel.zakat.show', $new)->with('success', __('zakat.done.reopened'));
    }

    public function destroy(Request $request, string $sheet): RedirectResponse
    {
        $row = Sheets::find(CurrentBusiness::get(), $request->user(), $sheet) ?? abort(404);

        try {
            Sheets::discard($row);
        } catch (ZakatException $e) {
            return redirect()->route('panel.zakat.show', $row)->with('error', $e->userMessage());
        }

        return redirect()->route('panel.zakat.index')->with('success', __('zakat.done.discarded'));
    }

    /** Another finished sheet of the same lunar year, so that nobody gives twice for one. */
    private static function near(ZakatSheet $sheet): ?ZakatSheet
    {
        $days = (int) ZakatSettings::get('year_days') - 30;

        return ZakatSheet::query()->where('kind', $sheet->kind)->where('state', ZakatSheet::FINAL)->where('series_id', '!=', $sheet->series_id)
            ->where('business_id', $sheet->business_id)->where('user_id', $sheet->user_id)
            ->whereBetween('on_day', [$sheet->on_day->subDays($days)->toDateString(), $sheet->on_day->addDays($days)->toDateString()])->orderByDesc('on_day')->first();
    }
}
