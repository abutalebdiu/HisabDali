<?php

namespace App\Modules\Featured\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Featured\Models\FeaturedListing;
use App\Modules\Featured\Requests\FeaturedDecisionRequest;
use App\Modules\Featured\Requests\FeaturedFreeRequest;
use App\Modules\Featured\Requests\FeaturedSettingsRequest;
use App\Modules\Featured\Support\FeaturedException;
use App\Modules\Featured\Support\FeaturedListings;
use App\Modules\Featured\Support\FeaturedRules;
use App\Modules\Featured\Support\FeaturedSettings;
use App\Modules\Featured\Support\FeaturedShow;
use App\Modules\Ledger\Support\Money;
use App\Support\Site\ShopCategories;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M21.03 Products in front for the admin (/admin/featured): payments to check, what runs, free ones, stopping, the rules. Added by hand (batch 18). */
class FeaturedController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) (is_string($request->query('q')) ? $request->query('q') : ''));
        $tab = in_array($request->query('show'), FeaturedListing::TABS, true) ? (string) $request->query('show') : FeaturedListing::WAITING;

        return view('featured::admin.index', [
            'rows' => FeaturedListing::query()->with(['business', 'listing'])->tab($tab)->search($search)
                ->orderBy('created_at', $tab === FeaturedListing::WAITING ? 'asc' : 'desc')->orderBy('id')->paginate((int) FeaturedSettings::get('per_page'))->withQueryString(),
            'tab' => $tab,
            'search' => $search,
            'counts' => collect(FeaturedListing::TABS)->mapWithKeys(fn (string $t) => [$t => FeaturedListing::query()->tab($t)->count()])->all(),
            'settings' => FeaturedSettings::all(),
        ]);
    }

    public function show(FeaturedListing $featuredListing): View
    {
        $featuredListing->load(['business', 'listing', 'creator', 'decider', 'stopper']);

        return view('featured::admin.show', [
            'row' => $featuredListing,
            'sums' => FeaturedShow::sums([$featuredListing->getKey()]),
            'why' => $featuredListing->isWaiting() ? FeaturedRules::whyNot($featuredListing->business, $featuredListing->listing) : null,
        ]);
    }

    public function create(): View
    {
        return view('featured::admin.create', ['on' => (bool) FeaturedSettings::get('on')]);
    }

    public function store(FeaturedFreeRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $row = FeaturedListings::free($request->listing(), $data['place'], $data['from'], (int) $data['days'], $data['note'], (string) $request->user('admin')->getKey());
        } catch (FeaturedException $e) {
            return back()->withInput()->withErrors([$e->field === 'listing' ? 'product' : $e->field => $e->userMessage()]);
        }

        return redirect()->route('admin.featured.show', $row)->with('success', __('featured.msg.free'));
    }

    public function approve(FeaturedDecisionRequest $request, FeaturedListing $featuredListing): RedirectResponse
    {
        $data = $request->validated();

        return $this->act($featuredListing, 'approved', fn () => FeaturedListings::approve($featuredListing, Money::toPaisa((string) $data['amount_received']), $data['note'] ?? null, $data['txn_id_corrected'] ?? null, (string) $request->user('admin')->getKey()));
    }

    public function reject(FeaturedDecisionRequest $request, FeaturedListing $featuredListing): RedirectResponse
    {
        return $this->act($featuredListing, 'rejected', fn () => FeaturedListings::reject($featuredListing, (string) $request->validated('reject_reason'), (string) $request->user('admin')->getKey()));
    }

    public function stop(FeaturedDecisionRequest $request, FeaturedListing $featuredListing): RedirectResponse
    {
        return $this->act($featuredListing, 'stopped', fn () => FeaturedListings::stop($featuredListing, (string) $request->validated('stop_reason'), (string) $request->user('admin')->getKey()));
    }

    public function settings(): View
    {
        return view('featured::admin.settings', ['settings' => FeaturedSettings::all(), 'categories' => ShopCategories::options(), 'paid' => FeaturedListing::query()->running()->where('is_free', false)->count()]);
    }

    public function saveSettings(FeaturedSettingsRequest $request): RedirectResponse
    {
        FeaturedSettings::save($request->values());

        return redirect()->route('admin.featured.settings')->with('success', __('featured.msg.settings'));
    }

    private function act(FeaturedListing $row, string $done, Closure $step): RedirectResponse
    {
        $to = redirect()->route('admin.featured.show', $row);

        try {
            $step();
        } catch (FeaturedException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('success', __('featured.msg.'.$done));
    }
}
