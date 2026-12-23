<?php

namespace App\Modules\QrMessages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Support\QrSubjects;
use App\Modules\QrMessages\Models\QrMessage;
use App\Modules\QrMessages\Models\QrMessageLine;
use App\Modules\QrMessages\Requests\QrAnswerRequest;
use App\Modules\QrMessages\Requests\QrReportRequest;
use App\Modules\QrMessages\Support\QrMessageBlocks;
use App\Modules\QrMessages\Support\QrMessageDuties;
use App\Modules\QrMessages\Support\QrMessageException;
use App\Modules\QrMessages\Support\QrMessagePhotos;
use App\Modules\QrMessages\Support\QrMessageReports;
use App\Modules\QrMessages\Support\QrMessages;
use App\Modules\QrMessages\Support\QrMessageSettings;
use App\Modules\QrMessages\Support\QrMessageSwitch;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** M35.04 What people wrote from the QR pages of the open business (/panel/qr_messages). Nothing here says who they are; not even that two messages are from one person. Added by hand (batch 23). */
class QrMessageController extends Controller
{
    public const TABS = ['new', 'open', 'closed', 'all'];

    public function index(Request $request): View
    {
        $businessId = (string) CurrentBusiness::id();
        $topic = in_array($request->query('topic'), QrMessageSwitch::TOPICS, true) ? (string) $request->query('topic') : null;
        $codes = QrCode::query()->whereIn('id', QrMessage::query()->select('qr_code_id'))->orderBy('kind')->orderByDesc('created_at')->limit(300)->get();
        // A new sticker of the same vehicle is the same vehicle: one line in the list.
        $codes = $codes->unique(fn (QrCode $c) => $c->kind.$c->subject_id)->values();
        $code = is_string($request->query('code')) ? $codes->firstWhere('id', $request->query('code')) : null;
        $rows = fn (?string $tab) => QrMessage::query()->when($topic, fn ($q) => $q->where('topic', $topic))->when($code, fn ($q) => $q->about($code))
            ->when($tab === 'new', fn ($q) => $q->where('owner_unread', '>', 0))->when(in_array($tab, ['open', 'closed'], true), fn ($q) => $q->where('state', $tab));
        $counts = collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $rows($t)->count()])->all();
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : ($counts['new'] > 0 ? 'new' : 'all');

        return view('qr_messages::panel.index', [
            'messages' => $rows($tab)->newFirst()->paginate((int) QrMessageSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'counts' => $counts, 'topic' => $topic, 'code' => $code, 'codes' => $codes, 'labels' => QrSubjects::labels($codes),
            'usual' => collect(QrMessageSwitch::KINDS)->mapWithKeys(fn (string $k) => [$k => QrMessageSwitch::usual($businessId, $k)])->all(),
        ]);
    }

    public function show(string $message): Response
    {
        $row = $this->find($message);
        QrMessages::read($row, QrMessageLine::OWNER);

        return response()->view('qr_messages::panel.show', [
            'message' => $row, 'lines' => $row->lines()->with('writer:id,name')->get(), 'record' => $row->recordUrl(),
            'blocked' => QrMessageBlocks::has($row), 'report' => QrMessageReports::lastOf($row), 'duties' => QrMessageDuties::of($row, CurrentBusiness::get()),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function photo(string $message, string $line): FileResponse
    {
        return QrMessagePhotos::show($this->find($message), $line);
    }

    public function answer(QrAnswerRequest $request, string $message): RedirectResponse
    {
        return $this->act($message, fn (QrMessage $row) => QrMessages::answer($row, (string) $request->validated('body'), (string) $request->user()->getKey()), 'answered');
    }

    public function close(Request $request, string $message): RedirectResponse
    {
        return $this->act($message, fn (QrMessage $row) => QrMessages::close($row, (string) $request->user()->getKey()), 'closed');
    }

    public function reopen(string $message): RedirectResponse
    {
        return $this->act($message, fn (QrMessage $row) => QrMessages::reopen($row), 'reopened');
    }

    public function block(Request $request, string $message): RedirectResponse
    {
        return $this->act($message, fn (QrMessage $row) => QrMessages::block($row, (string) $request->user()->getKey()), 'blocked');
    }

    public function unblock(string $message): RedirectResponse
    {
        return $this->act($message, fn (QrMessage $row) => QrMessages::unblock($row), 'unblocked');
    }

    public function report(QrReportRequest $request, string $message): RedirectResponse
    {
        return $this->act($message, fn (QrMessage $row) => QrMessageReports::report($row, (string) $request->user()->getKey(), (string) $request->validated('reason'), $request->validated('note')), 'reported');
    }

    /** @param Closure(QrMessage): mixed $do */
    private function act(string $id, Closure $do, string $done): RedirectResponse
    {
        $row = $this->find($id);
        $to = redirect()->route('panel.qr_messages.show', $row->getKey());

        try {
            $do($row);
        } catch (QrMessageException $e) {
            return $to->withInput()->with('error', $e->userMessage());
        }

        return $to->with('success', __('qr_messages.done.'.$done));
    }

    private function find(string $id): QrMessage
    {
        return QrMessage::query()->with('code')->findOrFail($id);
    }
}
