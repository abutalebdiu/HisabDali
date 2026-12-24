<?php

namespace App\Modules\FlatNotices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FlatNotices\Models\FlatMessage;
use App\Modules\FlatNotices\Models\FlatMonthAccount;
use App\Modules\FlatNotices\Requests\SmsPickRequest;
use App\Modules\FlatNotices\Support\BuildingSms;
use App\Modules\FlatNotices\Support\MonthAccounts;
use App\Modules\MosquePublic\Support\Figures;
use App\Modules\MosquePublic\Support\Months;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** M50.05 The account of a month for every member (/panel/flat_notices/accounts): look, publish, board, words, SMS, take back. Added by hand (batch 31). */
class MonthAccountController extends Controller
{
    use SmsPages;

    public function index(): View
    {
        $business = self::business();
        $rows = MonthAccounts::query($business)->where('state', FlatMonthAccount::PUBLISHED)->orderByDesc('month')->get();

        return view('flat_notices::accounts.index', ['months' => collect([...MonthAccounts::offered($business), ...$rows->map->ym()])->unique()->sortDesc()->values(), 'published' => $rows->keyBy->ym(), 'stale' => MonthAccounts::stale($business, $rows)]);
    }

    /** One month: what the books say now, to be published, and every version of it. */
    public function month(string $month): View
    {
        $business = self::business();
        $versions = MonthAccounts::query($business)->with(['publisher:id,name', 'closer:id,name'])->where('month', Months::first($month))->orderByDesc('version')->get();
        $may = in_array($month, MonthAccounts::offered($business), true);
        abort_if(! $may && $versions->isEmpty(), 404);
        $now = $may && Access::allows('community.building.notice.send') ? MonthAccounts::read($business, $month) : null;
        $published = $versions->first(fn (FlatMonthAccount $v) => $v->isPublished());

        return view('flat_notices::accounts.month', ['ym' => $month, 'versions' => $versions, 'published' => $published, 'stale' => $published !== null && MonthAccounts::stale($business, collect([$published])) !== [],
            // The look of what would be published, as a version that is not kept.
            'draft' => $now === null || Figures::isEmpty($now['figures']) ? null : (new FlatMonthAccount)->forceFill(['month' => Months::first($month), 'show_flats' => false] + $now), 'seal' => $now === null ? '' : MonthAccounts::seal($now), 'last' => $versions->first(), 'mayList' => Access::allows('community.building.charge.view')]);
    }

    public function publish(Request $request, string $month): RedirectResponse
    {
        $request->merge(['words' => BanglaInput::text($request->input('words'))]);
        $data = $request->validate(['words' => ['nullable', ...FieldRules::longText(600)], 'show_flats' => ['nullable', 'boolean'], 'seen' => ['required', 'string', 'size:64']], attributes: (array) __('flat_notices.fields'));

        return $this->trying(function () use ($request, $month, $data) {
            $row = MonthAccounts::publish(self::business(), $month, $data, (string) $request->user()->getKey());

            return redirect()->route('panel.flat_notices.accounts.show', $row)->with('success', __('flat_notices.done.published', ['month' => $row->monthLabel()]));
        });
    }

    public function show(FlatMonthAccount $account): View
    {
        $business = self::business();

        return view('flat_notices::accounts.show', ['account' => $account->load(['publisher:id,name', 'closer:id,name']), 'text' => MonthAccounts::text($business, $account), 'stale' => $account->isPublished() && MonthAccounts::stale($business, collect([$account])) !== [], 'may' => Access::allows('community.building.notice.send'),
            'sent' => FlatMessage::query()->where('kind', FlatMessage::ACCOUNT)->where('ref_id', $account->getKey())->where('state', FlatMessage::SENT)->count()]);
    }

    public function withdraw(Request $request, FlatMonthAccount $account): RedirectResponse
    {
        $request->merge(['reason' => BanglaInput::text($request->input('reason'))]);
        $data = $request->validate(['reason' => ['nullable', ...FieldRules::shortText(200)]], attributes: (array) __('flat_notices.fields'));

        return $this->trying(function () use ($request, $account, $data) {
            $row = MonthAccounts::withdraw($account, (string) ($data['reason'] ?? ''), (string) $request->user()->getKey());

            return redirect()->route('panel.flat_notices.accounts.month', $row->ym())->with('success', __('flat_notices.done.withdrawn', ['month' => $row->monthLabel()]));
        });
    }

    public function paper(FlatMonthAccount $account): View
    {
        abort_unless($account->isPublished(), 404);

        return view('flat_notices::print.account', ['layout' => ['show_signature' => true, 'language' => app()->getLocale()] + PrintLayout::for(self::business(), 'invoice', paper: 'a4'), 'title' => __('flat_notices.account.of_month', ['month' => $account->monthLabel()]), 'docNumber' => '', 'docDate' => Display::date($account->published_at->timezone('Asia/Dhaka')), 'account' => $account]);
    }

    public function sms(FlatMonthAccount $account): View
    {
        abort_unless($account->isPublished(), 404);
        $rows = self::rows($account);

        return view('flat_notices::sms', ['title' => __('flat_notices.account.of_month', ['month' => $account->monthLabel()]), 'back' => route('panel.flat_notices.accounts.show', $account), 'action' => route('panel.flat_notices.accounts.sms.send', $account), 'rows' => $rows, 'text' => null,
            'blocks' => BuildingSms::plan(self::business(), FlatMessage::ACCOUNT, (string) $account->getKey(), $rows)['blocks'], 'open' => BuildingSms::open()]);
    }

    public function sendSms(SmsPickRequest $request, FlatMonthAccount $account): View|RedirectResponse
    {
        abort_unless($account->isPublished(), 404);

        return $this->sending($request, FlatMessage::ACCOUNT, (string) $account->getKey(), self::rows($account), route('panel.flat_notices.accounts.sms.send', $account), route('panel.flat_notices.accounts.sms', $account), route('panel.flat_notices.accounts.show', $account));
    }

    /** @return Collection<string, object> */
    private static function rows(FlatMonthAccount $account): Collection
    {
        $text = MonthAccounts::sms(self::business(), $account);

        return BuildingSms::people(self::business())->each(fn (object $r) => $r->body = $text);
    }
}
