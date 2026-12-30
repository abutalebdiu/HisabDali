<?php

namespace App\Modules\SetOffs\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FeedDealers\Models\FeedDealer;
use App\Modules\FishArots\Models\FishArot;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\SetOffs\Requests\SetOffRequest;
use App\Modules\SetOffs\Requests\UndoSetOffRequest;
use App\Modules\SetOffs\Support\PartySetOffType;
use App\Modules\SetOffs\Support\SetOffException;
use App\Modules\SetOffs\Support\SetOffs;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M57.06, M13.05 One person's dues set off against each other: the form with a proposal, the paper, taking it back. Added by hand (batch 35). */
class SetOffController extends Controller
{
    public function create(Request $request): View
    {
        $id = old('party_id', $request->query('party'));
        abort_unless(is_string($id) && Str::isUuid($id), 404);
        $party = Party::query()->findOrFail($id);
        $open = SetOffs::open(CurrentBusiness::get(), (string) $party->getKey());
        $unseen = $this->unseen($party);
        $unseen && $open['goods'] = 0;

        return view('set_offs::set_offs.create', ['party' => $party, 'open' => $open, 'proposal' => SetOffs::proposal($open), 'possible' => SetOffs::possible($open), 'unseen' => $unseen, 'formKey' => (string) Str::uuid(), 'back' => $this->back($party)]);
    }

    public function store(SetOffRequest $request): RedirectResponse
    {
        $party = Party::query()->findOrFail($request->validated('party_id'));
        abort_if($request->details()['goods_paisa'] > 0 && $this->unseen($party), 403);

        return $this->doing(function () use ($request, $party) {
            $voucher = SetOffs::write(CurrentBusiness::get(), (string) $party->getKey(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.set_offs.show', $voucher)->with('success', __('set_offs.done.saved'));
        });
    }

    public function show(Voucher $voucher): View
    {
        abort_unless($voucher->voucher_type === SetOffs::TYPE, 404);
        $voucher->load(['party', 'creator:id,name', 'lines.account']);
        $party = $voucher->party;
        $unseen = $this->unseen($party);

        return view('set_offs::set_offs.show', [
            'voucher' => $voucher, 'party' => $party, 'lines' => $voucher->lines->where('line_kind', VoucherLine::PAYMENT)->values(), 'before' => array_diff_key((array) data_get($voucher->meta, 'before', []), $unseen ? ['goods' => 0] : []), 'goodsCode' => PartySetOffType::OWES[0],
            'mayUndo' => $voucher->isPosted() && Access::allows('core.ledger.loan.reverse'), 'back' => $this->back($party),
        ]);
    }

    public function undo(UndoSetOffRequest $request, Voucher $voucher): RedirectResponse
    {
        abort_unless($voucher->voucher_type === SetOffs::TYPE, 404);

        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $voucher) {
            SetOffs::undo($voucher, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.set_offs.show', $voucher)->with('success', __('set_offs.done.undone'));
        });
    }

    /** What they are owed for work stands on the same account as goods: only for who may see their pay. Batch 42 (M72.03). */
    private function unseen(Party $party): bool
    {
        return Suppliers::owedUnseen(CurrentBusiness::get(), (string) $party->getKey());
    }

    /** Where one came from: the dealer of a poultry farm, the arotdar of a fish farm, else the loans. @return array{0: string, 1: string} url, words */
    private function back(Party $party): array
    {
        $dealer = ModuleSwitch::on(CurrentBusiness::get(), 'M57') && Access::allows('agri.livestock.dealer.view') && FeedDealer::query()->where('party_id', $party->getKey())->exists();

        // Batch 47 (M85.04): the arotdar of a fish farm.
        if (! $dealer && ModuleSwitch::on(CurrentBusiness::get(), 'M85') && Access::allows('agri.fishery.arot.view') && FishArot::query()->where('party_id', $party->getKey())->exists()) {
            return [route('panel.fish_arots.show', $party), $party->name];
        }

        return $dealer ? [route('panel.feed_dealers.show', $party), $party->name] : [route('panel.loans.index', ['tab' => 'dadan']), __('loans.title')];
    }

    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (SetOffException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->with('error', $message);
        }
    }
}
