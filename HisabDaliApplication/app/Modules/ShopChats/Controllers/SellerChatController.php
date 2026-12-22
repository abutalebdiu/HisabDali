<?php

namespace App\Modules\ShopChats\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SellerOrders\Models\SellerOrder;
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
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** M20.04 Messages of buyers to the open business (/panel/shop_chats). A buyer's mobile is never shown here; it stands on the order once there is one. Added by hand (batch 17). */
class SellerChatController extends Controller
{
    public const TABS = ['unread', 'all'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $search = trim((string) $request->query('q', ''));
        $counts = ['unread' => ShopChats::unreadOfSeller($business), 'all' => ShopChat::query()->ofSeller($business)->count()];
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : ($counts['unread'] > 0 && $search === '' ? 'unread' : 'all');

        return view('shop_chats::panel.index', [
            'chats' => ShopChat::query()->ofSeller($business)->when($tab === 'unread', fn ($q) => $q->where('seller_unread', '>', 0))->search($search)->with('buyer')
                ->orderByDesc('last_at')->orderByDesc('id')->paginate((int) ChatSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'counts' => $counts, 'search' => $search,
        ]);
    }

    /** Write to the buyer of an order: the talk there is, else an empty one. */
    public function create(string $sellerOrder): View|RedirectResponse
    {
        $order = $this->order($sellerOrder);
        $chat = ChatSubject::order($order)->of((string) $order->buyer_user_id);

        return $chat !== null ? redirect()->route('panel.shop_chats.show', $chat) : view('shop_chats::panel.create', ['order' => $order]);
    }

    public function store(ChatMessageRequest $request, string $sellerOrder): RedirectResponse
    {
        $order = $this->order($sellerOrder);

        try {
            $chat = ShopChats::startForOrder($order, $request->user(), $request->words(), $request->photos());
        } catch (ChatException $e) {
            return redirect()->route('panel.shop_chats.create', $order)->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->to(route('panel.shop_chats.show', $chat).'#last');
    }

    public function show(Request $request, string $chat): Response
    {
        $row = $this->find($chat);
        [$messages, $older] = ShopChats::page($row, $request->integer('before') ?: null);
        ShopChats::read($row, ShopChat::SELLER);

        return $this->private('shop_chats::panel.show', [
            'chat' => $row, 'messages' => $messages, 'older' => $older, 'latest' => ! $request->filled('before'),
            'why' => ChatSettings::enabled() ? ChatBlocks::why((string) $row->business_id, (string) $row->user_id, ShopChat::SELLER) : 'off',
            'report' => ChatReports::lastOf($row, ShopChat::SELLER),
        ]);
    }

    public function fresh(Request $request, string $chat): Response
    {
        $row = $this->find($chat);
        $messages = ShopChats::after($row, max(0, $request->integer('after')));
        ShopChats::read($row, ShopChat::SELLER);

        return $this->private('shop_chats::partials.messages', ['chat' => $row, 'messages' => $messages, 'viewer' => ShopChat::SELLER, 'photoRoute' => 'panel.shop_chats.photo']);
    }

    public function write(ChatMessageRequest $request, string $chat): RedirectResponse
    {
        $row = $this->find($chat);

        try {
            ShopChats::write($row, ShopChat::SELLER, (string) $request->user()->getKey(), $request->words(), $request->photos());
        } catch (ChatException $e) {
            return redirect()->to(route('panel.shop_chats.show', $row).'#last')->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->to(route('panel.shop_chats.show', $row).'#last');
    }

    public function block(Request $request, string $chat): RedirectResponse
    {
        $row = $this->find($chat);
        $on = $request->boolean('on');
        $on ? ChatBlocks::block($row, ShopChat::SELLER, (string) $request->user()->getKey()) : ChatBlocks::unblock($row, ShopChat::SELLER);

        return redirect()->route('panel.shop_chats.show', $row)->with('success', __('shop_chat.done.'.($on ? 'blocked' : 'unblocked')));
    }

    public function report(ChatReportRequest $request, string $chat): RedirectResponse
    {
        $row = $this->find($chat);

        try {
            ChatReports::report($row, ShopChat::SELLER, $request->user(), (string) $request->validated('reason'), $request->validated('note'));
        } catch (ChatException $e) {
            return redirect()->route('panel.shop_chats.show', $row)->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.shop_chats.show', $row)->with('success', __('shop_chat.done.reported'));
    }

    public function photo(string $chat, string $photo): FileResponse
    {
        return ChatPhotos::show((string) $this->find($chat)->getKey(), $photo);
    }

    private function find(string $id): ShopChat
    {
        return ShopChat::query()->ofSeller(CurrentBusiness::get())->with(['business', 'buyer', 'listing', 'order'])->findOrFail($id);
    }

    private function order(string $id): SellerOrder
    {
        $order = SellerOrder::query()->with('business')->findOrFail($id);
        abort_unless(ShopChats::sellerMay($order), 404);

        return $order;
    }

    /** @param array<string, mixed> $data */
    private function private(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'no-store, private');
    }
}
