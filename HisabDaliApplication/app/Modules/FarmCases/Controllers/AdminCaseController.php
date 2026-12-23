<?php

namespace App\Modules\FarmCases\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Crop;
use App\Modules\CropPhotos\Support\PlantLooks;
use App\Modules\CropPhotos\Support\PlantPictures;
use App\Modules\FarmCases\Models\FarmCase;
use App\Modules\FarmCases\Requests\CaseAnswerRequest;
use App\Modules\FarmCases\Requests\CaseSettingsRequest;
use App\Modules\FarmCases\Support\CaseException;
use App\Modules\FarmCases\Support\CaseNotices;
use App\Modules\FarmCases\Support\Cases;
use App\Modules\FarmCases\Support\CaseSettings;
use App\Modules\FarmCases\Support\LinkedEntries;
use App\Modules\FarmKnowledge\Support\Knowledge;
use App\Support\BanglaInput;
use App\Support\Site\Locations;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M27.04 The experts' side (/admin/farm_cases): who waits longest first, one
 * expert at a time, answers with linked entries. Shown of the farm: its
 * name, district, upazila and crop; never who asked or a number. Added by
 * hand (batch 25).
 */
class AdminCaseController extends Controller
{
    /** Tab => states; "mine" is what this expert has open. */
    private const TABS = ['waiting' => [FarmCase::SENT], 'mine' => [FarmCase::TAKEN, FarmCase::ASKED_BACK, FarmCase::ANSWERED], 'taken' => [FarmCase::TAKEN, FarmCase::ASKED_BACK], 'answered' => [FarmCase::ANSWERED], 'ended' => FarmCase::ENDED];

    public function index(Request $request): View
    {
        $tab = array_key_exists((string) $request->query('status'), self::TABS) ? (string) $request->query('status') : 'waiting';
        $filters = [
            'crop' => Str::isUuid((string) $request->query('crop')) ? (string) $request->query('crop') : '',
            'district' => Locations::district((string) $request->query('district')) === null ? '' : (string) $request->query('district'),
            'q' => mb_substr(trim((string) BanglaInput::digits((string) $request->query('q'))), 0, 40),
        ];
        $me = $this->me($request);
        $rows = fn (string $tab) => FarmCase::everywhere()->whereIn('state', self::TABS[$tab])->when($tab === 'mine', fn (Builder $q) => $q->where('expert_id', $me))
            ->when($filters['crop'] !== '', fn (Builder $q) => $q->where('crop_id', $filters['crop']))->when($filters['district'] !== '', fn (Builder $q) => $q->where('district', $filters['district']))
            ->when($filters['q'] !== '', fn (Builder $q) => $q->where('number', 'ilike', '%'.addcslashes($filters['q'], '%_\\').'%'));

        return view('farm_cases::admin.index', [
            'cases' => $rows($tab)->with(['crop', 'expert', 'business'])->withCount('photos')
                ->when(in_array($tab, ['answered', 'ended'], true), fn (Builder $q) => $q->orderByDesc('last_at'), fn (Builder $q) => $q->orderByRaw('due_at asc nulls last'))->orderBy('id')
                ->paginate((int) CaseSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'counts' => array_map(fn (string $t) => $rows($t)->count(), array_combine(array_keys(self::TABS), array_keys(self::TABS))),
            'filters' => $filters, 'crops' => Crop::query()->whereIn('id', FarmCase::everywhere()->select('crop_id'))->orderBy('sort')->get()->mapWithKeys(fn (Crop $c) => [(string) $c->getKey() => $c->label()])->all(),
            'taking' => Cases::taking(), 'hasExpert' => Cases::hasExpert(),
        ]);
    }

    public function show(Request $request, string $case): View
    {
        $row = $this->find($case)->load(['crop', 'expert', 'business', 'look']);
        $messages = $row->messages()->with(['entries', 'photos', 'user'])->get();

        return view('farm_cases::admin.show', [
            'case' => $row, 'messages' => $messages, 'entries' => LinkedEntries::of($row, $messages), 'me' => $this->me($request), 'formKey' => (string) Str::uuid(),
            'published' => Knowledge::published('crop', (string) $row->crop_id), 'experts' => array_diff_key(CaseNotices::who(), [$this->me($request) => 1]),
            // What the AI had said to the farmer, with the names of the entries as they are now.
            'guessed' => $row->look === null ? [] : PlantLooks::entries($row->look, array_column((array) $row->look->guesses, 'key')),
            // Other questions of this farm about the same crop: what was said before.
            'before' => FarmCase::everywhere()->where('business_id', $row->business_id)->where('crop_id', $row->crop_id)->whereKeyNot($row->getKey())->orderByDesc('sent_at')->limit(5)->get(),
        ]);
    }

    public function take(Request $request, string $case): RedirectResponse
    {
        return $this->step($request, $case, 'taken', fn (FarmCase $row) => Cases::take($row, $this->me($request)));
    }

    public function speak(CaseAnswerRequest $request, string $case): RedirectResponse
    {
        $kind = (string) $request->validated('kind');

        return $this->step($request, $case, $kind, fn (FarmCase $row) => Cases::speak($row, $this->me($request), $kind, (string) $request->validated('body'),
            array_values((array) $request->validated('entries', [])), $request->pictures(), $request->boolean('see_somebody'), $request->validated('form_key')));
    }

    public function hand(Request $request, string $case): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'string', 'max:40'], 'note' => ['nullable', 'string', 'max:500']], [], ['to' => __('farm_cases.fields.to'), 'note' => __('farm_cases.fields.note')]);

        return $this->step($request, $case, 'handed', fn (FarmCase $row) => Cases::hand($row, $this->me($request), $data['to'] === 'queue' ? null : (string) $data['to'], trim((string) ($data['note'] ?? ''))));
    }

    public function photo(string $case, string $photo): Response
    {
        return PlantPictures::show($this->find($case)->photos()->whereKey($photo)->value('path'));
    }

    public function settings(): View
    {
        return view('farm_cases::admin.settings', ['settings' => CaseSettings::all(), 'defaults' => CaseSettings::defaults(), 'hasExpert' => Cases::hasExpert()]);
    }

    public function saveSettings(CaseSettingsRequest $request): RedirectResponse
    {
        CaseSettings::save($request->values());

        return redirect()->route('admin.farm_cases.settings')->with('success', __('farm_cases.settings.saved'));
    }

    /** @param Closure(FarmCase): FarmCase $do */
    private function step(Request $request, string $case, string $done, Closure $do): RedirectResponse
    {
        $row = $this->find($case);

        try {
            $do($row);
        } catch (CaseException $e) {
            return redirect()->route('admin.farm_cases.show', $row)->withInput($request->except('photos'))->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        return redirect()->route('admin.farm_cases.show', $row)->with('success', __('farm_cases.done.'.$done));
    }

    private function find(string $case): FarmCase
    {
        return FarmCase::everywhere()->findOrFail($case);
    }

    private function me(Request $request): string
    {
        return (string) $request->user('admin')->getKey();
    }
}
