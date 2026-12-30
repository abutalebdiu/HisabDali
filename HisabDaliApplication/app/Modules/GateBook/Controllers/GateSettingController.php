<?php

namespace App\Modules\GateBook\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\GateBook\Requests\GateSettingRequest;
use App\Modules\GateBook\Support\GateBook;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Display;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** M50.06 The book on and off, how long lines are kept, and the notice for the gate. Written by hand: switches, not a list (batch 51). */
class GateSettingController extends Controller
{
    use GatePages;

    public function edit(): Response
    {
        $business = self::business();

        return GateBook::isOn($business) ? self::page('settings', ['business' => $business]) : redirect()->route('panel.gate_book.index');
    }

    /** Switches the book on, and later changes its days: the same two fields. */
    public function save(GateSettingRequest $request): Response
    {
        $business = self::business();
        $was = GateBook::isOn($business);
        GateBook::open($business, (int) $request->validated('days'), $request->validated('ask'));

        return redirect()->route($was ? 'panel.gate_book.settings' : 'panel.gate_book.index')->with('success', __('gate_book.done.'.($was ? 'saved' : 'opened')));
    }

    /** Off; with a tick every line goes for good. */
    public function close(Request $request): Response
    {
        $wipe = $request->boolean('wipe');
        $gone = GateBook::close(self::business(), $wipe);

        return redirect()->route('panel.gate_book.index')->with('success', $wipe ? __('gate_book.done.wiped', ['n' => Display::number($gone)]) : __('gate_book.done.closed'));
    }

    /** A4 for the gate. */
    public function notice(): Response
    {
        $business = self::business();

        return self::page('print.notice', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: 'a4'), 'title' => __('gate_book.notice.title'), 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')), 'lines' => GateBook::notice($business)]);
    }
}
