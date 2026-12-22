<?php

namespace App\Modules\AdChats\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdChats\Models\AdChatReport;
use App\Modules\AdChats\Support\AdChatBlocks;
use App\Modules\AdChats\Support\AdChatException;
use App\Modules\AdChats\Support\AdChatPhotos;
use App\Modules\AdChats\Support\AdChatReports;
use App\Modules\AdChats\Support\AdChatRules;
use App\Modules\AdChats\Support\AdChats;
use App\Modules\ShopChats\Requests\ChatDecisionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** M80.06 Reported talks about personal ads at HisabDali (/admin/ad_chats). A talk nobody reported cannot be opened, and every reading is written down. Added by hand (batch 20). */
class AdminAdChatController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->query('status') === AdChatReport::CLOSED ? AdChatReport::CLOSED : AdChatReport::OPEN;

        return view('ad_chats::admin.index', [
            'reports' => AdChatReport::query()->where('state', $tab)->with(['chat.ad', 'chat.buyer', 'chat.poster', 'closer'])->orderBy('created_at', $tab === AdChatReport::OPEN ? 'asc' : 'desc')->orderBy('id')
                ->paginate((int) AdChatRules::get('per_page'))->withQueryString(),
            'tab' => $tab,
            'counts' => collect([AdChatReport::OPEN, AdChatReport::CLOSED])->mapWithKeys(fn (string $s) => [$s => AdChatReport::query()->where('state', $s)->count()])->all(),
        ]);
    }

    public function show(Request $request, string $chat): View
    {
        $row = AdChatReports::openForAdmin($chat);
        [$messages, $older] = AdChats::page($row, $request->integer('before') ?: null);

        return view('ad_chats::admin.show', [
            'chat' => $row, 'messages' => $messages, 'older' => $older, 'reports' => $row->reports()->with(['reporter', 'closer'])->get(), 'stopped' => AdChatBlocks::stopped($row),
        ]);
    }

    public function close(ChatDecisionRequest $request, string $chat, string $report): RedirectResponse
    {
        $row = AdChatReports::findForAdmin($chat);
        $to = redirect()->route('admin.ad_chats.index');

        try {
            AdChatReports::close($row->reports()->findOrFail($report), (string) $request->validated('result'), (string) $request->validated('answer'), (string) $request->user('admin')->getKey());
        } catch (AdChatException $e) {
            return $to->with('error', $e->userMessage());
        }

        return $to->with('success', __('shop_chat.done.report_closed'));
    }

    public function letAgain(string $chat): RedirectResponse
    {
        $row = AdChatReports::findForAdmin($chat);
        AdChatBlocks::letAgain($row);

        return redirect()->route('admin.ad_chats.show', $row)->with('success', __('shop_chat.done.let_again'));
    }

    public function photo(string $chat, string $photo): FileResponse
    {
        return AdChatPhotos::show((string) AdChatReports::findForAdmin($chat)->getKey(), $photo);
    }
}
