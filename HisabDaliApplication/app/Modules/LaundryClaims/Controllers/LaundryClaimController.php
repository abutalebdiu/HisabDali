<?php

namespace App\Modules\LaundryClaims\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LaundryBills\Controllers\SaysNo;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryClaims\Models\LaundryClaim;
use App\Modules\LaundryClaims\Requests\LaundryClaimRequest;
use App\Modules\LaundryClaims\Support\ClaimPhotos;
use App\Modules\LaundryClaims\Support\ClaimReport;
use App\Modules\LaundryClaims\Support\Claims;
use App\Modules\LaundryOrders\Models\LaundryLine;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use App\Modules\LaundryPrices\Models\LaundryWork;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M43.05 Claims for clothes: the list, a new one, one of them with its picture, the count of a month. Added by hand (batch 27). */
class LaundryClaimController extends Controller
{
    use SaysNo;

    /** One of these may write down what happened. */
    public const WRITE = ['service.laundry.claim.manage', 'service.laundry.work.manage'];

    public function index(Request $request): View
    {
        $state = in_array($request->query('state'), LaundryClaim::STATES, true) ? (string) $request->query('state') : null;
        $all = $request->query('state') === 'all';

        return view('laundry_claims::index', [
            'claims' => LaundryClaim::query()->with(['piece', 'line.garment', 'line.work', 'order', 'party:id,name', 'payments.voucher'])
                ->when($state !== null, fn ($q) => $q->where('state', $state), fn ($q) => $all ? $q : $q->whereIn('state', [LaundryClaim::OPEN, LaundryClaim::AGREED]))
                ->orderByDesc('no')->paginate((int) LaundrySettings::get('per_page'))->withQueryString(),
            'state' => $state ?? ($all ? 'all' : 'now'), 'writes' => Access::allowsAny(self::WRITE),
        ]);
    }

    /** ?piece=… or ?line=…; without either the tag is asked for (?tag=…). */
    public function create(Request $request): View|RedirectResponse
    {
        abort_unless(Access::allowsAny(self::WRITE), 403);
        [$pieceId, $lineId] = [old('piece_id', $request->query('piece')), old('line_id', $request->query('line'))];
        $tag = is_string($request->query('tag')) ? trim((string) BanglaInput::digits($request->query('tag'))) : '';
        $with = ['order', 'line.garment', 'line.work', 'garment'];
        $piece = Str::isUuid($pieceId) ? LaundryPiece::query()->with($with)->find($pieceId) : ($tag !== '' ? LaundryPiece::query()->with($with)->where('tag', $tag)->first() : null);
        $line = $piece?->line ?? (Str::isUuid($lineId) ? LaundryLine::query()->with(['order', 'garment', 'work'])->where('unit', LaundryWork::KG)->find($lineId) : null);

        if ($line !== null && ($there = Claims::standingFor($line, $piece)) !== null) {
            return redirect()->route('panel.laundry_claims.show', $there)->with('error', __('laundry_claims.errors.there', ['no' => $there->number()]));
        }

        return view('laundry_claims::create', [
            'piece' => $piece, 'line' => $line, 'order' => $piece?->order ?? $line?->order, 'tag' => $tag, 'key' => (string) old('form_key', Str::uuid()), 'today' => Bills::today(),
            'kind' => in_array($piece?->state, [LaundryPiece::MISSING, LaundryPiece::DAMAGED], true) ? $piece->state : null,
        ]);
    }

    public function store(LaundryClaimRequest $request): RedirectResponse
    {
        abort_unless(Access::allowsAny(self::WRITE), 403);

        return $this->trying(function () use ($request) {
            $business = CurrentBusiness::get();
            $path = $request->hasFile('photo') ? ClaimPhotos::store((string) $business->getKey(), $request->file('photo')) : null;

            try {
                $claim = Claims::open($business, $request->details() + ['photo_path' => $path], (string) $request->user()->getKey());
            } catch (\Throwable $e) {
                ClaimPhotos::remove($path);
                throw $e;
            }

            // The same form twice: the picture of the first stays.
            $path !== null && $claim->photo_path !== $path && ClaimPhotos::remove($path);

            return redirect()->route('panel.laundry_claims.show', $claim)->with('success', __('laundry_claims.done.opened', ['no' => $claim->number()]));
        });
    }

    public function show(LaundryClaim $claim): View
    {
        $business = CurrentBusiness::get();
        $claim->load(['piece', 'line.garment', 'line.work', 'order', 'party:id,name', 'payments.voucher', 'letoffVoucher', 'creator:id,name', 'decider:id,name']);
        $bill = Bills::standing($claim->order);

        return view('laundry_claims::show', [
            'claim' => $claim, 'bill' => $bill, 'work' => Claims::workPaisa($claim->line), 'owes' => $claim->order->party_id === null ? 0 : max(0, SalesBook::receivable((string) $business->getKey(), (string) $claim->order->party_id)),
            'manages' => Access::allows('service.laundry.claim.manage'), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => (string) old('form_key', Str::uuid()),
        ]);
    }

    public function photo(LaundryClaim $claim): Response
    {
        return ClaimPhotos::show($claim);
    }

    public function report(Request $request): View
    {
        $month = is_string($request->query('month')) ? (string) BanglaInput::digits($request->query('month')) : '';
        $now = Carbon::now('Asia/Dhaka')->format('Y-m');
        $month = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month) === 1 && $month <= $now ? $month : $now;

        return view('laundry_claims::report', ClaimReport::of(CurrentBusiness::get(), $month) + ['month' => $month, 'now' => $now]);
    }
}
