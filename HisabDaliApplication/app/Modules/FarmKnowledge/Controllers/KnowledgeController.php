<?php

namespace App\Modules\FarmKnowledge\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Crop;
use App\Models\Operation;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Requests\KnowledgeReportRequest;
use App\Modules\FarmKnowledge\Support\KnowledgeException;
use App\Modules\FarmKnowledge\Support\KnowledgePhotos;
use App\Modules\FarmKnowledge\Support\KnowledgeSettings;
use App\Modules\FarmKnowledge\Support\Reckoner;
use App\Modules\FarmKnowledge\Support\Reports;
use App\Modules\Operations\Support\OperationSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M27.03 What a farmer reads: own crops first, search by sign or name, one entry with its doses and a reckoner. Added by hand (batch 25). */
class KnowledgeController extends Controller
{
    private const PICTURE_RIGHTS = ['agri.advice.knowledge.view', 'agri.advice.photo.create', 'agri.advice.case.view', 'agri.livestock.unit.view'];

    public function index(Request $request): View
    {
        $running = $this->runningCrops();
        $subject = $this->pick($request, 'subject', KnowledgeEntry::SUBJECTS) ?? 'crop';
        $crop = $subject === 'crop' && $this->text($request, 'crop') !== '' ? Crop::query()->where('key', $this->text($request, 'crop'))->first() : null;
        $kind = $this->pick($request, 'kind', KnowledgeEntry::KINDS);
        $animal = $subject === 'animal' ? $this->pick($request, 'animal', KnowledgeEntry::ANIMALS) : null;
        $search = mb_substr($this->text($request, 'q'), 0, 100);

        $entries = KnowledgeEntry::query()->shown()->where('subject', $subject)->with(['crops', 'photos'])
            ->when($crop, fn ($q) => $q->whereHas('crops', fn ($c) => $c->whereKey($crop->getKey())))
            ->when($kind, fn ($q) => $q->where('kind', $kind))
            ->when($animal, fn ($q) => $q->whereJsonContains('animal_kinds', $animal))
            ->search($search)
            // Without a crop chosen, what is about the own crops comes first.
            ->when($crop === null && $subject === 'crop' && $running->isNotEmpty(), fn ($q) => $q->orderByRaw(
                'case when exists (select 1 from farm_knowledge_entry_crops x where x.entry_id = farm_knowledge_entries.id and x.crop_id = any(?::uuid[])) then 0 else 1 end',
                ['{'.implode(',', $running->modelKeys()).'}']))
            ->orderBy('name_bn')->orderBy('id')
            ->paginate((int) KnowledgeSettings::get('panel_page'))->withQueryString();

        return view('farm_knowledge::panel.index', [
            'entries' => $entries, 'running' => $running, 'subject' => $subject, 'crop' => $crop, 'kind' => $kind, 'animal' => $animal, 'search' => $search,
            'others' => Crop::query()->active()->get()->except($running->modelKeys()),
            'any' => $entries->total() > 0 || KnowledgeEntry::query()->shown()->exists(),
        ]);
    }

    public function show(Request $request, string $entry): View|RedirectResponse
    {
        $row = $this->entry($entry);

        // The address of an older version leads to the one shown now.
        if ((string) $row->getKey() !== $entry) {
            return redirect()->route('panel.farm_knowledge.show', [$row] + $request->only(['area', 'plot']));
        }

        return view('farm_knowledge::panel.show', ['entry' => $row] + $this->land($request, $row));
    }

    public function print(Request $request, string $entry): View
    {
        $row = $this->entry($entry);

        return view('farm_knowledge::panel.print', ['entry' => $row, 'business' => CurrentBusiness::get()] + $this->land($request, $row));
    }

    public function report(KnowledgeReportRequest $request, string $entry): RedirectResponse
    {
        $row = $this->entry($entry);

        try {
            Reports::write($row, CurrentBusiness::get(), $request->user(), (string) $request->validated('text'));
        } catch (KnowledgeException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.farm_knowledge.show', $row)->with('success', __('farm_knowledge.done.reported'));
    }

    public function photo(string $entry, string $photo): Response
    {
        abort_unless(collect(self::PICTURE_RIGHTS)->contains(fn (string $key) => Access::allows($key)), 403);

        return KnowledgePhotos::show(KnowledgeEntry::query()->shown()->findOrFail($entry), $photo);
    }

    private function entry(string $id): KnowledgeEntry
    {
        $key = KnowledgeEntry::query()->whereKey($id)->value('key');

        return KnowledgeEntry::query()->shown()->with(['crops', 'photos', 'treatments'])->where('key', $key)->firstOrFail();
    }

    /** Crops of the running cycles, the newest first. @return \Illuminate\Database\Eloquent\Collection<int, Crop> */
    private function runningCrops(): Collection
    {
        $ids = Operation::query()->ofType(Operation::CROP_CYCLE)->whereNotIn('status', OperationSettings::finalStatuses())->whereNotNull('crop_id')
            ->orderByDesc('starts_on')->pluck('crop_id')->unique()->values()->all();

        return Crop::query()->findMany($ids)->sortBy(fn (Crop $c) => array_search($c->getKey(), $ids, true))->values();
    }

    /** The land for the reckoner: a plot of the own, or an area typed in. @return array{plots: Collection, plot: ?Asset, area: ?string, areaWrong: bool, reckon: bool} */
    private function land(Request $request, KnowledgeEntry $entry): array
    {
        $reckon = $entry->mayShowDose() && $entry->treatments->contains(fn ($t) => Reckoner::fits($t));
        $plots = $reckon ? Asset::query()->active()->ofType($entry->subject === 'fish' ? 'pond' : 'land')->where('area_dec', '>', 0)->orderBy('name')->limit(200)->get() : collect();
        $plot = $plots->firstWhere('id', $this->text($request, 'plot'));
        $typed = (string) BanglaInput::number($this->text($request, 'area'));
        $area = $typed !== '' ? $typed : ($plot === null ? null : (string) $plot->area_dec);
        $wrong = $area !== null && (preg_match('/^\d{1,6}(\.\d{1,4})?$/', $area) !== 1 || (float) $area <= 0 || (float) $area > Reckoner::AREA_MAX);

        return ['plots' => $plots, 'plot' => $plot, 'area' => $wrong ? null : $area, 'areaWrong' => $wrong, 'typed' => $this->text($request, 'area'), 'reckon' => $reckon];
    }

    /** @param list<string> $allowed */
    private function pick(Request $request, string $key, array $allowed): ?string
    {
        $value = $this->text($request, $key);

        return in_array($value, $allowed, true) ? $value : null;
    }

    private function text(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? trim($value) : '';
    }
}
