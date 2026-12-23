<?php

namespace App\Modules\AdRatings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdRatings\Models\AdRating;
use App\Modules\AdRatings\Requests\AdRatingNoteRequest;
use App\Modules\AdRatings\Requests\AdRatingRequest;
use App\Modules\AdRatings\Support\AdRatingAsks;
use App\Modules\AdRatings\Support\AdRatingException;
use App\Modules\AdRatings\Support\AdRatingRight;
use App\Modules\AdRatings\Support\AdRatings;
use App\Modules\AdRatings\Support\AdRatingSums;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\Ads;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** M80.15 "বিজ্ঞাপনের মতামত" (/account/ad_ratings): what others say about me with one answer each, what I said, what I can still say, and the form for one talk. Talks and opinions of strangers are a 404. Added by hand (batch 24). */
class MyAdRatingController extends Controller
{
    public const TABS = ['me', 'given'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $of = fn (string $tab) => AdRating::query()->where($tab === 'me' ? 'poster_id' : 'user_id', $user->getKey());
        $counts = ['me' => $of('me')->count(), 'given' => $of('given')->count()];
        $tab = in_array($request->query('about'), self::TABS, true) ? (string) $request->query('about') : ($counts['me'] > 0 ? 'me' : 'given');

        return $this->own('ad_ratings::site.index', [
            'tab' => $tab, 'counts' => $counts, 'user' => $user, 'sum' => AdRatingSums::of((string) $user->getKey()),
            'ratings' => $of($tab)->with(['ad', 'chat'])->orderByDesc('written_at')->orderByDesc('id')->paginate(AdRatings::PER_PAGE)->withQueryString(),
            'waiting' => $tab === 'given' ? AdRatingRight::waiting($user)->with(['ad', 'poster:id,name'])->limit(20)->get()->filter(fn (AdChat $c) => AdRatingRight::why($c, $user) === null)->values() : collect(),
        ]);
    }

    /** The form for one talk: a new opinion, or the one that was given while it can be changed. */
    public function write(Request $request, string $chat): Response
    {
        $row = $this->chat($request, $chat);
        $rating = AdRatings::ofChat($row);

        return $this->own('ad_ratings::site.write', [
            'chat' => $row, 'rating' => $rating, 'why' => $rating === null ? AdRatingRight::why($row, $request->user())?->userMessage() : null, 'open' => $rating === null || AdRatings::mayChange($rating),
        ]);
    }

    public function save(AdRatingRequest $request, string $chat): RedirectResponse
    {
        $row = $this->chat($request, $chat);

        try {
            AdRatings::write($row, $request->user(), (int) $request->validated('stars'), $request->words(), $request->validated('body'));
        } catch (AdRatingException $e) {
            return redirect()->route('account.ad_ratings.write', $row)->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('account.ad_ratings.index', ['about' => 'given'])->with('status', __('ad_rating.done.written'));
    }

    public function answer(AdRatingNoteRequest $request, string $rating): RedirectResponse
    {
        return $this->act($request, $rating, 'answered', fn (AdRating $row) => AdRatings::answer($row, (string) $request->validated('answer')));
    }

    public function report(AdRatingNoteRequest $request, string $rating): RedirectResponse
    {
        return $this->act($request, $rating, 'reported', fn (AdRating $row) => AdRatings::report($row, (string) $request->validated('reason'), (string) $request->validated('note')));
    }

    /** After "sold": to whom. */
    public function ask(Request $request, string $ad): RedirectResponse
    {
        $row = Ads::mine($request->user(), $ad);
        $to = redirect()->route('account.ads.show', $row);
        $chosen = $request->input('buyer_chat');

        if (! is_string($chosen) || ! Str::isUuid($chosen) || $row->state !== Ad::SOLD) {
            return $to->withErrors(['buyer_chat' => __('ad_rating.errors.buyer')]);
        }

        $chat = AdRatingAsks::pick($row, $chosen);

        return $to->with('status', __('ad_rating.done.'.($chat !== null && AdRatingAsks::ask($row, $chat) ? 'asked' : 'asked_before')));
    }

    /** One's own talk as the one who asked about the ad. */
    private function chat(Request $request, string $id): AdChat
    {
        return AdChat::query()->ofPerson($request->user(), AdChat::BUYER)->with('ad.photos')->findOrFail($id);
    }

    private function act(Request $request, string $id, string $done, Closure $step): RedirectResponse
    {
        $row = AdRatings::about($request->user(), $id);
        $to = redirect()->to(route('account.ad_ratings.index', ['about' => 'me']).'#r-'.$row->getKey());

        try {
            $step($row);
        } catch (AdRatingException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('status', __('ad_rating.done.'.$done));
    }

    /** @param array<string, mixed> $data */
    private function own(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'no-store, private');
    }
}
