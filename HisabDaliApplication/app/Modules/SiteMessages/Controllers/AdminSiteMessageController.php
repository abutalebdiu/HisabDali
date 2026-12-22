<?php

namespace App\Modules\SiteMessages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SiteMessages\Models\SiteMessage;
use App\Modules\SiteMessages\Requests\SiteMessageWorkRequest;
use App\Modules\SiteMessages\Support\SiteMessageException;
use App\Modules\SiteMessages\Support\SiteMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** /admin/site_messages: what people sent from the contact page and the services, the oldest first; the number is masked until somebody who works on it asks for it. Added by hand (batch 20). */
class AdminSiteMessageController extends Controller
{
    public const TABS = ['open', 'late', 'mine', 'done', 'spam'];

    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '';
        $kind = in_array($request->query('kind'), SiteMessage::KINDS, true) ? (string) $request->query('kind') : null;
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : 'open';
        $adminId = (string) $request->user('admin')->getKey();

        return view('site_messages::admin.index', [
            'messages' => $this->of($tab, $adminId)->search($search)->when($kind !== null, fn ($q) => $q->where('kind', $kind))->with('taker')
                ->orderBy(in_array($tab, SiteMessage::CLOSED, true) ? 'closed_at' : 'due_by', in_array($tab, SiteMessage::CLOSED, true) ? 'desc' : 'asc')->orderBy('id')
                ->paginate((int) SiteMessages::setting('per_page'))->withQueryString(),
            'tab' => $tab, 'search' => $search, 'kind' => $kind,
            'counts' => collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of($t, $adminId)->count()])->all(),
        ]);
    }

    public function show(string $message): View
    {
        return $this->page($this->find($message));
    }

    public function work(SiteMessageWorkRequest $request, string $message): RedirectResponse
    {
        $row = $this->find($message);
        $to = redirect()->route('admin.site_messages.show', $row->number);

        try {
            $row = SiteMessages::work((string) $row->getKey(), (string) $request->validated('state'), $request->validated('note'), (string) $request->user('admin')->getKey());
        } catch (SiteMessageException $e) {
            return $to->withInput()->withErrors(['note' => $e->userMessage()]);
        }

        return $to->with('success', __('site_messages.saved', ['number' => $row->number]));
    }

    /** Only in the answer to this press; the next page has it masked again. */
    public function number(string $message): View
    {
        $row = $this->find($message);

        return $this->page($row, SiteMessages::number($row));
    }

    private function page(SiteMessage $row, ?string $mobile = null): View
    {
        return view('site_messages::admin.show', [
            'message' => $row, 'mobile' => $mobile, 'notes' => $row->notes()->with('admin')->get(),
            'others' => SiteMessage::query()->where('mobile', $row->mobile)->whereKeyNot($row->getKey())->orderByDesc('created_at')->limit(10)->get(),
        ]);
    }

    private function find(string $number): SiteMessage
    {
        return SiteMessage::query()->where('number', $number)->with('taker')->firstOrFail();
    }

    private function of(string $tab, string $adminId)
    {
        return match ($tab) {
            'late' => SiteMessage::query()->open()->where('due_by', '<=', now()),
            'mine' => SiteMessage::query()->open()->where('taken_by', $adminId),
            'done', 'spam' => SiteMessage::query()->where('state', $tab),
            default => SiteMessage::query()->open(),
        };
    }
}
