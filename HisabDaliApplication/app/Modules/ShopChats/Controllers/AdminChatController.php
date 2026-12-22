<?php

namespace App\Modules\ShopChats\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ShopChats\Models\ShopChatReport;
use App\Modules\ShopChats\Requests\ChatDecisionRequest;
use App\Modules\ShopChats\Requests\ChatSettingsRequest;
use App\Modules\ShopChats\Support\ChatBlocks;
use App\Modules\ShopChats\Support\ChatException;
use App\Modules\ShopChats\Support\ChatPhotos;
use App\Modules\ShopChats\Support\ChatReading;
use App\Modules\ShopChats\Support\ChatReports;
use App\Modules\ShopChats\Support\ChatSettings;
use App\Modules\ShopChats\Support\ShopChats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** M20.04 HisabDali's side of the chat (/admin/shop_chats): what was reported, one such talk to read (written in the audit, ChatReading), and the rules. Added by hand (batch 17). */
class AdminChatController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->query('status') === ShopChatReport::CLOSED ? ShopChatReport::CLOSED : ShopChatReport::OPEN;

        return view('shop_chats::admin.index', [
            'reports' => ShopChatReport::query()->where('state', $tab)->with(['chat.business', 'chat.buyer', 'closer'])->orderBy('created_at', $tab === ShopChatReport::OPEN ? 'asc' : 'desc')->orderBy('id')
                ->paginate((int) ChatSettings::get('per_page'))->withQueryString(),
            'tab' => $tab,
            'counts' => collect([ShopChatReport::OPEN, ShopChatReport::CLOSED])->mapWithKeys(fn (string $s) => [$s => ShopChatReport::query()->where('state', $s)->count()])->all(),
        ]);
    }

    public function show(Request $request, string $chat): View
    {
        $row = ChatReading::open($chat);
        [$messages, $older] = ShopChats::page($row, $request->integer('before') ?: null);

        return view('shop_chats::admin.show', [
            'chat' => $row, 'messages' => $messages, 'older' => $older, 'why' => ChatReading::why($row),
            'reports' => $row->reports()->with(['reporter', 'closer'])->get(),
            'stopped' => in_array('support', ChatBlocks::between((string) $row->business_id, (string) $row->user_id), true),
        ]);
    }

    public function close(ChatDecisionRequest $request, string $chat, string $report): RedirectResponse
    {
        $row = ChatReading::find($chat);
        $to = redirect()->route('admin.shop_chats.index');

        try {
            ChatReports::close(ShopChatReport::query()->where('shop_chat_id', $row->getKey())->findOrFail($report), (string) $request->validated('result'), (string) $request->validated('answer'), (string) $request->user('admin')->getKey());
        } catch (ChatException $e) {
            return $to->with('error', $e->userMessage());
        }

        return $to->with('success', __('shop_chat.done.report_closed'));
    }

    public function letAgain(string $chat): RedirectResponse
    {
        $row = ChatReading::find($chat);
        ChatBlocks::letAgain($row);

        return redirect()->route('admin.shop_chats.show', $row)->with('success', __('shop_chat.done.let_again'));
    }

    public function photo(string $chat, string $photo): FileResponse
    {
        return ChatPhotos::show((string) ChatReading::find($chat)->getKey(), $photo);
    }

    public function settings(): View
    {
        return view('shop_chats::admin.settings', ['settings' => ChatSettings::all(), 'defaults' => ChatSettings::defaults()]);
    }

    public function saveSettings(ChatSettingsRequest $request): RedirectResponse
    {
        ChatSettings::save($request->values());

        return redirect()->route('admin.shop_chats.settings')->with('success', __('shop_chat.settings.saved'));
    }
}
