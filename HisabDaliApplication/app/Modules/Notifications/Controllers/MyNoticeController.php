<?php

namespace App\Modules\Notifications\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Notifications\Support\NotifySettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M22.02 Notices on the website (/account/notices), for somebody who only
 * buys: the panel's own page needs a business. Those that belong to no
 * business: orders, complaints, reviews, saved products. Added by hand
 * (batch 17).
 */
class MyNoticeController extends Controller
{
    public function index(Request $request): View
    {
        return view('notifications::site.index', [
            'notices' => $this->mine($request)->orderByDesc('created_at')->orderByDesc('id')->paginate((int) NotifySettings::get('per_page')),
            'unread' => $this->mine($request)->unread()->count(),
        ]);
    }

    /** Marks it read and goes to its page. */
    public function open(Request $request, string $notice): RedirectResponse
    {
        $row = $this->mine($request)->whereKey($notice)->firstOrFail();
        Notify::markRead($request->user(), $row);

        return $row->safeUrl() === null ? redirect()->route('account.notices') : redirect($row->safeUrl());
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->mine($request)->unread()->update(['read_at' => now(), 'status' => Notification::READ, 'updated_at' => now()]);

        return redirect()->route('account.notices')->with('status', __('my_notices.all_read'));
    }

    private function mine(Request $request)
    {
        return Notification::query()->visibleTo($request->user())->whereNull('business_id');
    }
}
