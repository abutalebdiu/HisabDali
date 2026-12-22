<?php

namespace App\Modules\AdChats\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdChats\Support\AdCalls;
use App\Modules\AdChats\Support\AdChatBlocks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** M80.05 Who wants to be called about one's own ads (/account/messages/calls). Added by hand (batch 20). */
class AdCallController extends Controller
{
    public function index(Request $request): Response
    {
        return response()->view('ad_chats::site.calls', ['calls' => AdCalls::list($request->user()), 'numbers' => AdCalls::maySeeNumbers($request->user())])->header('Cache-Control', 'no-store, private');
    }

    public function done(Request $request, string $call): RedirectResponse
    {
        AdCalls::done($request->user(), $call);

        return redirect()->route('account.ad_calls.index')->with('status', __('ad_chat.done.call_done'));
    }

    public function block(Request $request, string $call): RedirectResponse
    {
        AdChatBlocks::block((string) AdCalls::ofPoster($request->user(), $call)->user_id, (string) $request->user()->getKey());

        return redirect()->route('account.ad_calls.index')->with('status', __('ad_chat.done.blocked'));
    }
}
