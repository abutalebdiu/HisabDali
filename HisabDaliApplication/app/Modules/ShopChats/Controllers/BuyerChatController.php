<?php

namespace App\Modules\ShopChats\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ShopChats\Models\ShopChat;
use App\Modules\ShopChats\Requests\ChatMessageRequest;
use App\Modules\ShopChats\Requests\ChatReportRequest;
use App\Modules\ShopChats\Support\ChatBlocks;
use App\Modules\ShopChats\Support\ChatException;
use App\Modules\ShopChats\Support\ChatPhotos;
use App\Modules\ShopChats\Support\ChatReports;
use App\Modules\ShopChats\Support\ChatSettings;
use App\Modules\ShopChats\Support\ChatSubject;
use App\Modules\ShopChats\Support\ShopChats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** M20.04 The buyer's messages to shops (/account/chats). Every talk is asked for as their own; a stranger's is a 404. Added by hand (batch 17). */
class BuyerChatController extends Controller
{
    public function index(Request $request): View
    {
        return view('shop_chats::site.index', [
            'chats' => ShopChat::query()->ofBuyer($request->user())->with(['business'])->orderByDesc('last_at')->orderByDesc('id')->paginate((int) ChatSettings::get('per_page')),
        ]);
    }

    /** The page behind every "send a message" button: the talk there is, else an empty one that begins with the first message. */
    public function create(Request $request): Response|RedirectResponse
    {
        $subject = ChatSubject::forBuyer($request->query(), $request->user()) ?? abort(404);

        if (($chat = $subject->of((string) $request->user()->getKey())) !== null) {
            return redirect()->route('account.chats.show', $chat);
        }

        return $this->private('shop_chats::site.create', ['subject' => $subject, 'why' => ShopChats::whyNot($subject, $request->user())]);
    }

    public function store(ChatMessageRequest $request): RedirectResponse
    {
        $subject = ChatSubject::forBuyer($request->only(['listing', 'order', 'shop']), $request->user()) ?? abort(404);

        try {
            $chat = ShopChats::start($subject, $request->user(), $request->words(), $request->photos());
        } catch (ChatException $e) {
            return redirect()->route('account.chats.create', $subject->query())->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->to(route('account.chats.show', $chat).'#last');
    }

    public function show(Request $request, string $chat): Response
    {
        $row = $this->find($request, $chat);
        [$messages, $older] = ShopChats::page($row, $request->integer('before') ?: null);
        ShopChats::read($row, ShopChat::BUYER);

        return $this->private('shop_chats::site.show', [
            'chat' => $row, 'messages' => $messages, 'older' => $older, 'latest' => ! $request->filled('before'),
            'why' => ChatSettings::enabled() ? ChatBlocks::why((string) $row->business_id, (string) $row->user_id, ShopChat::BUYER) : 'off',
            'report' => ChatReports::lastOf($row, ShopChat::BUYER),
        ]);
    }

    /** What came since the page was drawn, as a piece of the page. */
    public function fresh(Request $request, string $chat): Response
    {
        $row = $this->find($request, $chat);
        $messages = ShopChats::after($row, max(0, $request->integer('after')));
        ShopChats::read($row, ShopChat::BUYER);

        return $this->private('shop_chats::partials.messages', ['chat' => $row, 'messages' => $messages, 'viewer' => ShopChat::BUYER, 'photoRoute' => 'account.chats.photo']);
    }

    public function write(ChatMessageRequest $request, string $chat): RedirectResponse
    {
        $row = $this->find($request, $chat);

        try {
            ShopChats::write($row, ShopChat::BUYER, (string) $request->user()->getKey(), $request->words(), $request->photos());
        } catch (ChatException $e) {
            return redirect()->to(route('account.chats.show', $row).'#last')->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->to(route('account.chats.show', $row).'#last');
    }

    public function block(Request $request, string $chat): RedirectResponse
    {
        $row = $this->find($request, $chat);
        $on = $request->boolean('on');
        $on ? ChatBlocks::block($row, ShopChat::BUYER, (string) $request->user()->getKey()) : ChatBlocks::unblock($row, ShopChat::BUYER);

        return redirect()->route('account.chats.show', $row)->with('status', __('shop_chat.done.'.($on ? 'blocked' : 'unblocked')));
    }

    public function report(ChatReportRequest $request, string $chat): RedirectResponse
    {
        $row = $this->find($request, $chat);

        try {
            ChatReports::report($row, ShopChat::BUYER, $request->user(), (string) $request->validated('reason'), $request->validated('note'));
        } catch (ChatException $e) {
            return redirect()->route('account.chats.show', $row)->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('account.chats.show', $row)->with('status', __('shop_chat.done.reported'));
    }

    public function photo(Request $request, string $chat, string $photo): FileResponse
    {
        return ChatPhotos::show((string) $this->find($request, $chat)->getKey(), $photo);
    }

    private function find(Request $request, string $id): ShopChat
    {
        return ShopChat::query()->ofBuyer($request->user())->with(['business', 'listing', 'order.shopOrder'])->findOrFail($id);
    }

    /** @param array<string, mixed> $data */
    private function private(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'no-store, private');
    }
}
