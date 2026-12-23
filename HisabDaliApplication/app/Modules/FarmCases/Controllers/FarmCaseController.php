<?php

namespace App\Modules\FarmCases\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CropPhotos\Models\CropPhoto;
use App\Modules\CropPhotos\Support\PlantChoice;
use App\Modules\CropPhotos\Support\PlantPictures;
use App\Modules\FarmCases\Models\FarmCase;
use App\Modules\FarmCases\Models\FarmCaseMessage;
use App\Modules\FarmCases\Requests\CaseReplyRequest;
use App\Modules\FarmCases\Requests\FarmCaseRequest;
use App\Modules\FarmCases\Support\CaseException;
use App\Modules\FarmCases\Support\Cases;
use App\Modules\FarmCases\Support\CaseSettings;
use App\Modules\FarmCases\Support\LinkedEntries;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M27.04 The farmer's side (/panel/farm_cases): ask an expert, write back, end it, say what came of it. Added by hand (batch 25). */
class FarmCaseController extends Controller
{
    public function index(): View
    {
        return view('farm_cases::panel.index', [
            'cases' => FarmCase::query()->with(['crop', 'operation'])->orderByRaw("case when state = 'asked_back' then 0 when state = 'answered' then 1 when state in ('sent', 'taken') then 2 else 3 end")
                ->orderByDesc('last_at')->orderBy('id')->paginate((int) CaseSettings::get('per_page')),
            'closed' => Cases::closedReason(),
        ]);
    }

    public function create(Request $request): View
    {
        $look = Str::isUuid((string) $request->query('photo')) ? CropPhoto::query()->with('files')->find((string) $request->query('photo')) : null;
        $start = $look === null ? [] : Cases::openFrom($look);
        $crop = $start['crop_id'] ?? PlantChoice::cropId($request->query('crop'));

        return view('farm_cases::panel.create', [
            'whyNot' => Cases::whyNot((string) CurrentBusiness::id()), 'plants' => PlantChoice::options(), 'look' => $look, 'start' => $start,
            'chosen' => PlantChoice::value($crop, $start['operation_id'] ?? null), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(FarmCaseRequest $request): RedirectResponse
    {
        try {
            $case = Cases::send(CurrentBusiness::get(), (string) $request->user()->getKey(), $request->values(), $request->pictures());
        } catch (CaseException $e) {
            return back()->withInput($request->except('photos'))->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.farm_cases.show', $case)->with('success', __('farm_cases.done.sent'));
    }

    public function show(FarmCase $farmCase): View
    {
        $farmCase->load(['crop', 'operation']);
        $messages = $farmCase->messages()->where('kind', '!=', FarmCaseMessage::NOTE)->with(['entries', 'photos'])->get();

        return view('farm_cases::panel.show', ['case' => $farmCase, 'messages' => $messages, 'entries' => LinkedEntries::of($farmCase, $messages), 'formKey' => (string) Str::uuid()]);
    }

    public function reply(CaseReplyRequest $request, FarmCase $farmCase): RedirectResponse
    {
        return $this->step($farmCase, 'replied', fn () => Cases::reply($farmCase, (string) $request->user()->getKey(), (string) $request->validated('body'), $request->pictures(), $request->validated('form_key')), $request);
    }

    public function close(Request $request, FarmCase $farmCase): RedirectResponse
    {
        $helped = (string) $request->validate(['helped' => ['required', ...FieldRules::oneOf(FarmCase::HELPED)]], ['helped.required' => __('farm_cases.errors.helped')])['helped'];

        return $this->step($farmCase, 'closed', fn () => Cases::close($farmCase, $helped), $request);
    }

    public function withdraw(Request $request, FarmCase $farmCase): RedirectResponse
    {
        return $this->step($farmCase, 'withdrawn', fn () => Cases::withdraw($farmCase), $request);
    }

    public function outcome(Request $request, FarmCase $farmCase): RedirectResponse
    {
        $words = (string) $request->validate(['outcome' => ['required', 'string', 'min:3', 'max:'.(int) CaseSettings::get('outcome_max')]], [], ['outcome' => __('farm_cases.fields.outcome')])['outcome'];

        return $this->step($farmCase, 'outcome', fn () => Cases::outcome($farmCase, $words), $request);
    }

    public function photo(FarmCase $farmCase, string $photo): Response
    {
        return PlantPictures::show($farmCase->photos()->whereKey($photo)->value('path'));
    }

    private function step(FarmCase $case, string $done, Closure $do, Request $request): RedirectResponse
    {
        try {
            $do();
        } catch (CaseException $e) {
            return back()->withInput($request->except('photos'))->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        return redirect()->route('panel.farm_cases.show', $case)->with('success', __('farm_cases.done.'.$done));
    }
}
