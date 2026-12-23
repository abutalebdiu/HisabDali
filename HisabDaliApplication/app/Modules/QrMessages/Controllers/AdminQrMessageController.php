<?php

namespace App\Modules\QrMessages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\QrMessages\Models\QrMessageBlock;
use App\Modules\QrMessages\Models\QrMessageReport;
use App\Modules\QrMessages\Requests\QrDecisionRequest;
use App\Modules\QrMessages\Requests\QrMessageSettingsRequest;
use App\Modules\QrMessages\Support\QrMessageException;
use App\Modules\QrMessages\Support\QrMessagePhotos;
use App\Modules\QrMessages\Support\QrMessageReports;
use App\Modules\QrMessages\Support\QrMessageSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** M35.04 HisabDali's side (/admin/qr_messages): what a business reported, one such message to read (written in the audit), senders who were stopped, and the limits. A message nobody reported cannot be opened. Added by hand (batch 23). */
class AdminQrMessageController extends Controller
{
    public const TABS = [QrMessageReport::OPEN, QrMessageReport::CLOSED, 'stopped'];

    public function index(Request $request): View
    {
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : QrMessageReport::OPEN;
        $all = fn (string $state) => QrMessageReport::withoutGlobalScope('business')->where('state', $state);
        $stopped = fn () => QrMessageBlock::query()->whereNull('business_id');
        $many = (int) QrMessageSettings::get('per_page');

        return view('qr_messages::admin.index', [
            'tab' => $tab, 'counts' => ['open' => $all('open')->count(), 'closed' => $all('closed')->count(), 'stopped' => $stopped()->count()],
            'reports' => $tab === 'stopped' ? null : $all($tab)->with(['message', 'business', 'closer'])->orderBy('created_at', $tab === QrMessageReport::OPEN ? 'asc' : 'desc')->orderBy('id')->paginate($many)->withQueryString(),
            'blocks' => $tab !== 'stopped' ? null : $stopped()->with(['message', 'person', 'maker'])->orderByDesc('created_at')->orderBy('id')->paginate($many)->withQueryString(),
        ]);
    }

    public function show(string $message): View
    {
        $row = QrMessageReports::openForAdmin($message);

        return view('qr_messages::admin.show', [
            'message' => $row, 'lines' => $row->lines()->get(), 'reports' => $row->reports()->with(['reporter', 'closer'])->get(),
            'block' => QrMessageBlock::query()->whereNull('business_id')->where('qr_message_id', $row->getKey())->first(),
        ]);
    }

    public function photo(string $message, string $line): FileResponse
    {
        return QrMessagePhotos::show(QrMessageReports::findForAdmin($message), $line);
    }

    public function close(QrDecisionRequest $request, string $message, string $report): RedirectResponse
    {
        $row = QrMessageReports::findForAdmin($message);
        $to = redirect()->route('admin.qr_messages.index');

        try {
            QrMessageReports::close(QrMessageReport::withoutGlobalScope('business')->where('qr_message_id', $row->getKey())->findOrFail($report),
                (string) $request->validated('result'), (string) $request->validated('answer'), (string) $request->user('admin')->getKey());
        } catch (QrMessageException $e) {
            return $to->with('error', $e->userMessage());
        }

        return $to->with('success', __('qr_messages.done.report_closed'));
    }

    public function letAgain(string $block): RedirectResponse
    {
        QrMessageReports::letAgain(QrMessageBlock::query()->whereNull('business_id')->findOrFail($block));

        return redirect()->route('admin.qr_messages.index', ['status' => 'stopped'])->with('success', __('qr_messages.done.let_again'));
    }

    public function settings(): View
    {
        return view('qr_messages::admin.settings', ['settings' => QrMessageSettings::all(), 'defaults' => QrMessageSettings::defaults()]);
    }

    public function saveSettings(QrMessageSettingsRequest $request): RedirectResponse
    {
        QrMessageSettings::save($request->values());

        return redirect()->route('admin.qr_messages.settings')->with('success', __('qr_messages.settings.saved'));
    }
}
