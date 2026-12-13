<?php

namespace App\Modules\DataExports\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\DataExports\Models\DataExport;
use App\Modules\DataExports\Support\DataExports;
use App\Modules\DataExports\Support\ExportException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M26.07 "আমার তথ্য" on the website (PG-W24, /account/my-data). Written by
 * hand (the person may have no business, so the page is in the website's
 * account area like "আমার ডিভাইস").
 *
 *  - index: the personal card with the last 5 exports (status, size,
 *    expiry, download), and one line per business the person owns with a
 *    link to its business card on /panel/data-exports;
 *  - store: a personal copy (no permission, no code; FR-M26.07-01);
 *  - link: a signed link for one part after MSG-M26.07-06, then straight
 *    to it (counts one download, FR-M26.07-11);
 *  - download: the signed link itself (requester only; also serves
 *    business copies, whose links the panel page makes);
 *  - cancel: queued → cancelled, ready → expired.
 * Errors follow §10: NOT_FOUND for another person's export (404).
 */
class MyDataController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('data_exports::my_data.index', [
            'exports' => DataExports::recent($user, 'personal'),
            'open' => DataExports::openFor($user, 'personal'),
            'owned' => Business::query()->where('owner_id', $user->getKey())->where('status', '!=', 'closed')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['language' => ['nullable', 'in:bn,en']]);

        try {
            [$export, $replayed] = DataExports::request($request->user(), 'personal', null, ['language' => $request->input('language')], 'web');
        } catch (ExportException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('account.data_exports.index')
            ->with('status', __($replayed ? 'data_exports.msg.already_running' : 'data_exports.msg.queued'));
    }

    public function link(Request $request, DataExport $export): RedirectResponse
    {
        try {
            $link = DataExports::link($export, $request->user(), max(1, (int) $request->input('part', 1)));
        } catch (ExportException $e) {
            return self::refuse($e, back());
        }

        return redirect()->away($link['url']);
    }

    public function download(Request $request, DataExport $export): Response
    {
        try {
            return DataExports::download($export, $request->user(), max(1, (int) $request->query('part', 1)));
        } catch (ExportException $e) {
            abort($e->errorCode === 'NOT_FOUND' ? 404 : ($e->errorCode === 'FORBIDDEN' ? 403 : 410), $e->getMessage());
        }
    }

    public function cancel(Request $request, DataExport $export): RedirectResponse
    {
        try {
            $status = DataExports::cancelByUser($export, $request->user());
        } catch (ExportException $e) {
            return self::refuse($e, back());
        }

        return back()->with('status', __($status === 'cancelled' ? 'data_exports.msg.cancelled' : 'data_exports.msg.file_removed'));
    }

    /** NOT_FOUND → 404, FORBIDDEN → 403, the rest back to the page with the message. */
    public static function refuse(ExportException $e, RedirectResponse $back): RedirectResponse
    {
        abort_if($e->errorCode === 'NOT_FOUND', 404);
        abort_if($e->errorCode === 'FORBIDDEN', 403, $e->getMessage());

        return $back->with('error', $e->getMessage());
    }
}
