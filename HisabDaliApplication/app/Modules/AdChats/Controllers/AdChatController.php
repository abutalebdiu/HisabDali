<?php

namespace App\Modules\AdChats\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Requests\AdChatReportRequest;
use App\Modules\AdChats\Requests\AdMessageRequest;
use App\Modules\AdChats\Requests\AdOfferAnswerRequest;
use App\Modules\AdChats\Support\AdCalls;
use App\Modules\AdChats\Support\AdChatBlocks;
use App\Modules\AdChats\Support\AdChatException;
use App\Modules\AdChats\Support\AdChatPhotos;
use App\Modules\AdChats\Support\AdChatReports;
use App\Modules\AdChats\Support\AdChatRules;
use App\Modules\AdChats\Support\AdChats;
use App\Modules\AdChats\Support\AdContacts;
use App\Modules\AdChats\Support\AdOffers;
use App\Modules\AdWriter\Support\AdReplies;
use App\Modules\Classifieds\Models\Ad;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** M80.06 A person's talks about ads (/account/messages), as the one who asked and as the poster. A stranger's talk is a 404. No number is ever shown here. Added by hand (batch 20). */
class AdChatController extends Controller
{
    public const TABS = ['all', AdChat::POSTER, AdChat::BUYER];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $tab = in_array($request->query('about'), self::TABS, true) ? (string) $request->query('about') : 'all';
        $of = fn (string $t) => AdChat::query()->ofPerson($user, $t === 'all' ? null : $t);

        return $this->private('ad_chats::site.index', [
            'chats' => $of($tab)->with(['ad', 'buyer:id,name', 'poster:id,name'])->orderByDesc('last_at')->orderByDesc('id')->paginate((int) AdChatRules::get('per_page'))->withQueryString(),
            'tab' => $tab, 'counts' => collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $of($t)->count()])->all(),
            'user' => $user, 'calls' => AdCalls::waitingFor($user), 'blocks' => AdChatBlocks::of($user),
        ]);
    }

    /** Behind the "chat" button: the talk there is, else an empty one that begins with the first message. */
    public function create(Request $request, string $ad): Response|RedirectResponse
    {
        $row = Ad::query()->sent()->with(['category', 'photos'])->findOrFail($ad);

        if (($chat = AdChats::about($request->user(), $row)) !== null) {
            return redirect()->to(route('account.ad_chats.show', $chat).'#last');
        }

        $why = AdContacts::whyNot($request->user(), $row);

        if (! $row->isShown()) {
            return redirect()->route('ads.index')->with('status', __('ad_chat.errors.gone'));
        }

        return $this->private('ad_chats::site.create', ['ad' => $row, 'why' => $why ?? (AdChatRules::get('chat_on') ? null : 'off')]);
    }

    public function store(AdMessageRequest $request, string $ad): RedirectResponse
    {
        abort_unless(Ad::query()->sent()->whereKey($ad)->exists(), 404);

        try {
            $chat = AdChats::start($request->user(), $ad, $request->words(), $request->photos(), $request->ready(AdChat::BUYER));
        } catch (AdChatException $e) {
            return redirect()->route('account.ad_chats.create', $ad)->withInput()->withErrors([$e->field === 'contact' ? 'body' : $e->field => $e->userMessage()]);
        }

        return redirect()->to(route('account.ad_chats.show', $chat).'#last');
    }

    public function show(Request $request, string $chat): Response
    {
        $row = $this->find($request, $chat);
        $side = $row->sideOf($request->user());
        [$messages, $older] = AdChats::page($row, $request->integer('before') ?: null);
        AdChats::read($row, $side);

        return $this->private('ad_chats::site.show', [
            'chat' => $row, 'viewer' => $side, 'messages' => $messages, 'older' => $older, 'latest' => ! $request->filled('before'),
            'why' => AdChats::whyNotWrite($row, $side), 'shut' => AdChats::whyShut($row, $side),
            'block' => AdChatBlocks::why($row->personOf($side), $row->personOf(AdChat::other($side))),
            'offer' => AdOffers::lastOf($row), 'report' => AdChatReports::lastOf($row, $side), 'shown' => $row->ad?->isShown() ?? false,
        ]);
    }

    /** What came since the page was drawn, as a piece of the page. */
    public function fresh(Request $request, string $chat): Response
    {
        $row = $this->find($request, $chat);
        $side = $row->sideOf($request->user());
        $messages = AdChats::after($row, max(0, $request->integer('after')));
        AdChats::read($row, $side);

        return $this->private('ad_chats::partials.messages', ['chat' => $row, 'messages' => $messages, 'viewer' => $side, 'photoRoute' => 'account.ad_chats.photo']);
    }

    public function write(AdMessageRequest $request, string $chat): RedirectResponse
    {
        return $this->act($request, $chat, function (AdChat $row) use ($request) {
            $side = $row->sideOf($request->user());
            AdChats::write($row, $request->user(), $request->words(), $request->photos(), $request->ready($side));
            // M80.17 (batch 48): was it the answer the AI proposed?
            $side === AdChat::POSTER && AdReplies::sent($row, $request->user(), $request->words());
        });
    }

    public function answer(AdOfferAnswerRequest $request, string $chat): RedirectResponse
    {
        return $this->act($request, $chat, fn (AdChat $row) => AdOffers::answer($row, $request->user(), (string) $request->validated('answer'), $request->otherPaisa()));
    }

    public function agree(Request $request, string $chat): RedirectResponse
    {
        return $this->act($request, $chat, fn (AdChat $row) => AdOffers::agree($row, $request->user()));
    }

    public function takeBack(Request $request, string $chat): RedirectResponse
    {
        return $this->act($request, $chat, fn (AdChat $row) => AdOffers::takeBack($row, $request->user()));
    }

    public function block(Request $request, string $chat): RedirectResponse
    {
        $row = $this->find($request, $chat);
        $side = $row->sideOf($request->user());
        $on = $request->boolean('on');
        $on ? AdChatBlocks::block($row->personOf(AdChat::other($side)), $row->personOf($side)) : AdChatBlocks::unblock($row->personOf(AdChat::other($side)), $row->personOf($side));

        return redirect()->route('account.ad_chats.show', $row)->with('status', __('ad_chat.done.'.($on ? 'blocked' : 'unblocked')));
    }

    /** From the list of blocked people: also those without a talk. */
    public function unblock(Request $request, string $block): RedirectResponse
    {
        $row = AdChatBlocks::of($request->user())->firstWhere('id', $block) ?? abort(404);
        AdChatBlocks::unblock((string) $row->user_id, (string) $request->user()->getKey());

        return redirect()->route('account.ad_chats.index')->with('status', __('ad_chat.done.unblocked'));
    }

    public function report(AdChatReportRequest $request, string $chat): RedirectResponse
    {
        $row = $this->find($request, $chat);

        try {
            AdChatReports::report($row, $request->user(), (string) $request->validated('reason'), $request->validated('note'));
        } catch (AdChatException $e) {
            return redirect()->route('account.ad_chats.show', $row)->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('account.ad_chats.show', $row)->with('status', __('ad_chat.done.reported'));
    }

    public function photo(Request $request, string $chat, string $photo): FileResponse
    {
        return AdChatPhotos::show((string) $this->find($request, $chat)->getKey(), $photo);
    }

    private function find(Request $request, string $id): AdChat
    {
        return AdChat::query()->ofPerson($request->user())->with(['ad.photos', 'buyer:id,name', 'poster:id,name'])->findOrFail($id);
    }

    private function act(Request $request, string $chat, Closure $do): RedirectResponse
    {
        $row = $this->find($request, $chat);
        $to = redirect()->to(route('account.ad_chats.show', $row).'#last');

        try {
            $do($row);
        } catch (AdChatException $e) {
            return $to->withInput()->withErrors([$e->field === 'contact' ? 'body' : $e->field => $e->userMessage()]);
        }

        return $to;
    }

    /** @param array<string, mixed> $data */
    private function private(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'no-store, private');
    }
}
