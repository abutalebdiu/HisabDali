<?php

namespace App\Modules\MosquePublic\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Committees\Support\Posts;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\MosquePublic\Models\MosquePublicAccount;
use App\Modules\MosquePublic\Requests\ApproveAccountsRequest;
use App\Modules\MosquePublic\Requests\PrepareAccountsRequest;
use App\Modules\MosquePublic\Support\DonorList;
use App\Modules\MosquePublic\Support\Months;
use App\Modules\MosquePublic\Support\PublicAccounts;
use App\Modules\MosquePublic\Support\PublicPage;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrMatrix;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use App\Support\FieldRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M48.06 The accounts everybody may see (/panel/mosque_public): the months, a
 * month with its versions, one version as it will look, the approval, taking
 * back and the paper for the notice board. Added by hand (batch 30).
 */
class MosquePublicController extends Controller
{
    private const PREPARE = 'community.mosque.public.prepare';

    private const APPROVE = 'community.mosque.public.approve';

    public function index(): View
    {
        $business = $this->business();
        $rows = MosquePublicAccount::query()->whereIn('state', [MosquePublicAccount::DRAFT, MosquePublicAccount::PUBLISHED])->orderByDesc('month')->get();
        $offered = Months::offered($business);

        return view('mosque_public::index', [
            'months' => collect([...$offered, ...$rows->map->ym()])->unique()->sortDesc()->values(),
            'drafts' => $rows->filter->isDraft()->keyBy->ym(), 'published' => $published = $rows->filter->isPublished()->keyBy->ym(),
            'stale' => PublicAccounts::stale($business, $published->values()), 'may' => Access::allows(self::PREPARE),
        ] + $this->page($business));
    }

    public function month(string $month): View
    {
        $business = $this->business();
        $versions = MosquePublicAccount::query()->with(['preparer:id,name', 'approver:id,name', 'closer:id,name'])->where('month', Months::first($month))->orderByDesc('version')->get();
        $can = in_array($month, Months::offered($business), true);
        abort_if(! $can && $versions->isEmpty(), 404);

        return view('mosque_public::month', ['ym' => $month, 'versions' => $versions, 'can' => $can, 'over' => Months::isOver($month), 'last' => $versions->first(fn ($v) => $v->isDraft()) ?? $versions->first(),
            'stale' => PublicAccounts::stale($business, $versions->filter(fn ($v) => $v->isPublished() || $v->isDraft())->values()), 'may' => Access::allows(self::PREPARE)]);
    }

    public function store(PrepareAccountsRequest $request, string $month): RedirectResponse
    {
        return $this->trying(function () use ($request, $month) {
            $row = PublicAccounts::prepare($this->business(), $month, $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.mosque_public.show', $row)->with('success', __('mosque_public.done.prepared', ['month' => $row->monthLabel()]));
        });
    }

    public function show(Request $request, MosquePublicAccount $account): View
    {
        $business = $this->business();
        $open = $account->isDraft() || $account->isPublished();

        return view('mosque_public::show', [
            'account' => $account, 'list' => DonorList::show($account), 'over' => Months::isOver($account->ym()), 'stale' => $open && ! PublicAccounts::matches($business, $account),
            'mayPrepare' => Access::allows(self::PREPARE), 'mayApprove' => Access::allows(self::APPROVE), 'own' => (string) $account->prepared_by === (string) $request->user()->getKey(),
            'posts' => collect(PublicAccounts::posts($business))->mapWithKeys(fn (string $p) => [$p => Posts::label($p)])->all(), 'seal' => PublicAccounts::seal($account),
        ] + $this->page($business));
    }

    public function approve(ApproveAccountsRequest $request, MosquePublicAccount $account): RedirectResponse
    {
        return $this->trying(function () use ($request, $account) {
            $row = PublicAccounts::approve($account, $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.mosque_public.show', $row)->with('success', __('mosque_public.done.published', ['month' => $row->monthLabel()]));
        });
    }

    public function withdraw(Request $request, MosquePublicAccount $account): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', ...FieldRules::shortText(200)]], attributes: (array) __('mosque_public.fields'));

        return $this->trying(function () use ($request, $account, $data) {
            $row = PublicAccounts::withdraw($account, $data['reason'], (string) $request->user()->getKey());

            return redirect()->route('panel.mosque_public.month', $row->ym())->with('success', __('mosque_public.done.withdrawn', ['month' => $row->monthLabel()]));
        });
    }

    public function drop(Request $request, MosquePublicAccount $account): RedirectResponse
    {
        return $this->trying(function () use ($request, $account) {
            $row = PublicAccounts::drop($account, (string) $request->user()->getKey());

            return redirect()->route('panel.mosque_public.month', $row->ym())->with('success', __('mosque_public.done.dropped'));
        });
    }

    /** A4: a draft for the meeting of the committee, a published one for the notice board with the QR code of the page. */
    public function paper(MosquePublicAccount $account): View
    {
        $business = $this->business();
        abort_unless($account->isDraft() || $account->isPublished(), 404);
        $code = $account->isPublished() ? PublicPage::code($business) : null;
        $layout = PrintLayout::for($business, 'invoice', paper: 'a4');

        return view('mosque_public::print', ['layout' => ['show_signature' => $account->isDraft(), 'language' => app()->getLocale()] + $layout, 'title' => __('mosque_public.paper.title', ['month' => $account->monthLabel()]),
            'docNumber' => '', 'docDate' => Display::date($account->isPublished() ? $account->published_at->timezone('Asia/Dhaka') : now('Asia/Dhaka')), 'account' => $account, 'list' => DonorList::show($account),
            'code' => $code, 'svg' => $code === null ? null : QrMatrix::svg(route('qr.accounts', $code->token), 34)]);
    }

    /** @return array{code: ?QrCode, open: bool, module: bool} how the page for everybody stands */
    private function page(Business $business): array
    {
        return ['code' => PublicPage::current($business), 'open' => PublicPage::code($business) !== null, 'module' => QrCodes::moduleOn($business)];
    }

    /** Whoever prepares or approves may look. */
    private function business(): Business
    {
        abort_unless(Access::allowsAny([self::PREPARE, self::APPROVE]), 403);

        return CurrentBusiness::get();
    }

    /** @param Closure(): RedirectResponse $do */
    private function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (CommunityException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', in_array($e->field, ['account', 'month'], true) ? $e->userMessage() : null);
        }
    }
}
