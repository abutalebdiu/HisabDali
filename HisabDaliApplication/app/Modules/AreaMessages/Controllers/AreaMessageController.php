<?php

namespace App\Modules\AreaMessages\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Division;
use App\Modules\AreaMessages\Models\AreaMessage;
use App\Modules\AreaMessages\Requests\AreaMessageRequest;
use App\Modules\AreaMessages\Requests\AreaReasonRequest;
use App\Modules\AreaMessages\Requests\AreaSettingsRequest;
use App\Modules\AreaMessages\Support\AreaAudience;
use App\Modules\AreaMessages\Support\AreaMessageException;
use App\Modules\AreaMessages\Support\AreaMessages;
use App\Modules\AreaMessages\Support\AreaSender;
use App\Modules\AreaMessages\Support\AreaSettings;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\Locations\Support\LocationSearch;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M22.05 Messages to everybody in a place (/admin/area_messages): choose the
 * place, write, see how many it reaches and what it costs, ask a second
 * admin, watch it go, stop it. Added by hand (batch 18).
 */
class AreaMessageController extends Controller
{
    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $state = in_array($request->query('state'), AreaMessage::STATES, true) ? (string) $request->query('state') : '';
        $counts = AreaMessage::query()->toBase()->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');

        return view('area_messages::admin.index', [
            'rows' => AreaMessage::query()->when($state !== '', fn ($q) => $q->where('state', $state))->search($search)->orderByDesc('created_at')->orderByDesc('id')->paginate((int) AreaSettings::get('per_page'))->withQueryString(),
            'state' => $state, 'search' => $search, 'counts' => collect(AreaMessage::STATES)->mapWithKeys(fn (string $s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
        ]);
    }

    /** Step one, also to change the place later: down the tree, or by a word. */
    public function place(Request $request): View
    {
        $message = is_string($request->query('message')) ? AreaMessage::query()->where('state', AreaMessage::DRAFT)->whereKey($request->query('message'))->first() : null;
        $at = is_string($request->query('at')) ? AreaMessages::findPlace($request->query('at')) : null;
        $words = is_string($request->query('q')) ? trim($request->query('q')) : '';

        return view('area_messages::admin.place', [
            'message' => $message, 'at' => $at, 'words' => $words,
            'found' => $words === '' ? null : LocationSearch::run($words, AreaMessage::LEVELS, 30),
            'below' => $at === null ? Division::query()->active()->ordered()->get() : ($at->level() === 'union' ? collect() : $at->childLocations()->active()->pickable()->ordered()->get()),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        return $this->form(null, $request->query('place'));
    }

    public function store(AreaMessageRequest $request): RedirectResponse
    {
        $message = AreaMessages::save(null, $request->values(), (string) $request->user('admin')->getKey());

        return redirect()->route('admin.area_messages.show', $message)->with('success', __('area_messages.msg.saved'));
    }

    public function show(AreaMessage $areaMessage): View
    {
        $areaMessage->load(['creator', 'writer', 'asker', 'approver', 'stopper']);
        $sent = in_array($areaMessage->state, [AreaMessage::SENDING, AreaMessage::STOPPED, AreaMessage::DONE], true) || ($areaMessage->state === AreaMessage::CANCELLED && $areaMessage->started_at !== null);

        return view('area_messages::admin.show', [
            'message' => $areaMessage,
            'count' => $sent || $areaMessage->state === AreaMessage::CANCELLED ? null : AreaAudience::count($areaMessage),
            'figures' => $sent ? AreaSender::figures($areaMessage) : null,
            'smsOn' => AreaSettings::smsOn($areaMessage->kind),
            'smsLeft' => $areaMessage->by_sms ? AreaSender::smsLeftToday() : null,
            'types' => BusinessTypeCatalog::all()->whereIn('key', (array) $areaMessage->business_types),
            'history' => AuditLog::query()->where('subject_type', 'area_message')->where('subject_id', $areaMessage->getKey())->orderByDesc('created_at')->limit(50)->get(),
        ]);
    }

    public function edit(Request $request, AreaMessage $areaMessage): View|RedirectResponse
    {
        return $areaMessage->isEditable() ? $this->form($areaMessage, $request->query('place'))
            : redirect()->route('admin.area_messages.show', $areaMessage)->with('error', __('area_messages.errors.locked'));
    }

    public function update(AreaMessageRequest $request, AreaMessage $areaMessage): RedirectResponse
    {
        return $this->act($areaMessage, 'saved', fn () => AreaMessages::save($areaMessage, $request->values(), (string) $request->user('admin')->getKey()));
    }

    public function destroy(AreaMessage $areaMessage): RedirectResponse
    {
        try {
            AreaMessages::delete($areaMessage);
        } catch (AreaMessageException $e) {
            return redirect()->route('admin.area_messages.show', $areaMessage)->with('error', $e->userMessage());
        }

        return redirect()->route('admin.area_messages.index')->with('success', __('area_messages.msg.deleted'));
    }

    public function ask(Request $request, AreaMessage $areaMessage): RedirectResponse
    {
        return $this->act($areaMessage, 'asked', fn () => AreaMessages::ask($areaMessage, (string) $request->user('admin')->getKey()));
    }

    public function approve(Request $request, AreaMessage $areaMessage): RedirectResponse
    {
        return $this->act($areaMessage, 'approved', fn () => AreaMessages::approve($areaMessage, (string) $request->user('admin')->getKey()));
    }

    public function reject(AreaReasonRequest $request, AreaMessage $areaMessage): RedirectResponse
    {
        return $this->act($areaMessage, 'rejected', fn () => AreaMessages::reject($areaMessage, (string) $request->validated('reason')));
    }

    public function stop(AreaReasonRequest $request, AreaMessage $areaMessage): RedirectResponse
    {
        return $this->act($areaMessage, 'stopped', fn () => AreaMessages::stop($areaMessage, (string) $request->validated('reason'), (string) $request->user('admin')->getKey()));
    }

    public function goOn(AreaMessage $areaMessage): RedirectResponse
    {
        return $this->act($areaMessage, 'went_on', fn () => AreaMessages::goOn($areaMessage));
    }

    public function cancel(AreaReasonRequest $request, AreaMessage $areaMessage): RedirectResponse
    {
        return $this->act($areaMessage, 'cancelled', fn () => AreaMessages::cancel($areaMessage, (string) $request->validated('reason'), (string) $request->user('admin')->getKey()));
    }

    public function settings(): View
    {
        return view('area_messages::admin.settings', ['settings' => AreaSettings::all(), 'cost' => AreaAudience::partCostE4()]);
    }

    public function saveSettings(AreaSettingsRequest $request): RedirectResponse
    {
        AreaSettings::save($request->values());

        return redirect()->route('admin.area_messages.settings')->with('success', __('area_messages.msg.settings'));
    }

    private function form(?AreaMessage $message, mixed $place): View|RedirectResponse
    {
        $typed = is_string(old('place')) ? old('place') : (is_string($place) ? $place : ($message === null ? null : ($message->level === AreaMessage::COUNTRY ? AreaMessage::COUNTRY : $message->level.':'.$message->location_id)));
        $model = $typed === null ? null : AreaMessages::findPlace($typed);

        if ($typed !== AreaMessage::COUNTRY && $model === null) {
            return redirect()->route('admin.area_messages.place');
        }

        return view('area_messages::admin.form', [
            'message' => $message, 'place' => $model === null ? AreaMessage::COUNTRY : $model->level().':'.$model->getKey(),
            'placeName' => $model === null ? __('area_messages.country') : ($model->level() === 'division' ? __('area_messages.division_of', ['name' => $model->label()]) : $model->displayLabel()),
            'types' => BusinessTypeCatalog::all(),
        ]);
    }

    private function act(AreaMessage $message, string $done, Closure $step): RedirectResponse
    {
        $to = redirect()->route('admin.area_messages.show', $message);

        try {
            $step();
        } catch (AreaMessageException $e) {
            return $to->with('error', $e->userMessage());
        }

        return $to->with('success', __('area_messages.msg.'.$done));
    }
}
