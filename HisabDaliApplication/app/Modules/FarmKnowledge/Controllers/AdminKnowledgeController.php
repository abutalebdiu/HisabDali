<?php

namespace App\Modules\FarmKnowledge\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Crop;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Models\KnowledgeReport;
use App\Modules\FarmKnowledge\Requests\KnowledgeEntryRequest;
use App\Modules\FarmKnowledge\Requests\KnowledgePhotoRequest;
use App\Modules\FarmKnowledge\Requests\KnowledgeSettingsRequest;
use App\Modules\FarmKnowledge\Support\Entries;
use App\Modules\FarmKnowledge\Support\KnowledgeException;
use App\Modules\FarmKnowledge\Support\KnowledgePhotos;
use App\Modules\FarmKnowledge\Support\KnowledgeSettings;
use App\Modules\FarmKnowledge\Support\Reports;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M27.03 Entries for the admin: list, writing a draft, its pictures, what farmers told, the rules. Added by hand (batch 25). */
class AdminKnowledgeController extends Controller
{
    /** Tabs of the list; "due" = the day to check again comes within the days of the rule. */
    private const TABS = ['published', 'in_check', 'draft', 'due', 'outdated', 'withdrawn'];

    public function index(Request $request): View
    {
        $text = fn (string $key): string => is_string($request->query($key)) ? trim((string) $request->query($key)) : '';
        $tab = in_array($text('state'), self::TABS, true) ? $text('state') : 'published';
        $filters = [
            'q' => mb_substr($text('q'), 0, 100),
            'subject' => in_array($text('subject'), KnowledgeEntry::SUBJECTS, true) ? $text('subject') : null,
            'kind' => in_array($text('kind'), KnowledgeEntry::KINDS, true) ? $text('kind') : null,
            'crop' => $text('crop') !== '' ? Crop::query()->where('key', $text('crop'))->first() : null,
        ];
        $found = fn () => KnowledgeEntry::query()->search($filters['q'])
            ->when($filters['subject'], fn (Builder $q, string $v) => $q->where('subject', $v))
            ->when($filters['kind'], fn (Builder $q, string $v) => $q->where('kind', $v))
            ->when($filters['crop'], fn (Builder $q, Crop $c) => $q->whereHas('crops', fn ($x) => $x->whereKey($c->getKey())));

        return view('farm_knowledge::admin.index', [
            'entries' => $this->tab($found(), $tab)->with(['crops', 'photos', 'creator'])->withCount(['treatments', 'reports as open_reports' => fn (Builder $q) => $q->where('state', KnowledgeReport::NEW)])
                ->orderBy('name_bn')->orderBy('id')->paginate((int) KnowledgeSettings::get('per_page'))->withQueryString(),
            'counts' => collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->tab($found(), $t)->count()])->all(),
            'tab' => $tab,
            'filters' => $filters,
            'crops' => Crop::query()->active()->get(),
        ]);
    }

    public function show(KnowledgeEntry $entry): View
    {
        $entry->load(['crops', 'treatments', 'photos', 'creator', 'withdrawer', 'reports' => fn ($q) => $q->where('state', KnowledgeReport::NEW)->with('business')->latest()]);
        $versions = KnowledgeEntry::query()->where('key', $entry->key)->with(['crops', 'treatments', 'photos', 'creator'])->orderByDesc('version')->get();

        return view('farm_knowledge::admin.show', [
            'entry' => $entry,
            'versions' => $versions,
            'changed' => $versions->mapWithKeys(function (KnowledgeEntry $v) use ($versions) {
                $before = $versions->first(fn (KnowledgeEntry $o) => $o->version < $v->version);

                return [$v->getKey() => $before === null ? [] : Entries::changedFields($v, $before)];
            })->all(),
            'missing' => $entry->state === KnowledgeEntry::DRAFT ? Entries::missing($entry) : [],
            'last' => $this->lastPost((string) auth('admin')->id()),
        ]);
    }

    public function create(): View
    {
        return view('farm_knowledge::admin.form', ['entry' => new KnowledgeEntry, 'crops' => Crop::options()]);
    }

    public function store(KnowledgeEntryRequest $request): RedirectResponse
    {
        $entry = Entries::create(...$request->values(), by: $request->user('admin'));

        return redirect()->route('admin.farm_knowledge.show', $entry)->with('success', __('farm_knowledge.done.created'));
    }

    public function edit(KnowledgeEntry $entry): View|RedirectResponse
    {
        if (! $entry->isWriting()) {
            return redirect()->route('admin.farm_knowledge.show', $entry)->withErrors(['state' => __('farm_knowledge.errors.not_draft')]);
        }

        // A crop that is not kept in the list any more stays ticked where it was.
        return view('farm_knowledge::admin.form', ['entry' => $entry->load(['crops', 'treatments']), 'crops' => $entry->crops->mapWithKeys(fn (Crop $c) => [$c->getKey() => $c->label()])->all() + Crop::options()]);
    }

    public function update(KnowledgeEntryRequest $request, KnowledgeEntry $entry): RedirectResponse
    {
        try {
            [$data, $treatments] = $request->values();
            Entries::save($entry, $data, $treatments, (int) $request->input('rev'), $request->user('admin'));
        } catch (KnowledgeException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('admin.farm_knowledge.show', $entry)->with('success', __('farm_knowledge.done.saved'));
    }

    public function destroy(KnowledgeEntry $entry): RedirectResponse
    {
        try {
            Entries::delete($entry);
        } catch (KnowledgeException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('admin.farm_knowledge.index', ['state' => 'draft'])->with('success', __('farm_knowledge.done.deleted'));
    }

    public function photo(KnowledgeEntry $entry, string $photo): Response
    {
        return KnowledgePhotos::show($entry, $photo);
    }

    public function addPhoto(KnowledgePhotoRequest $request, KnowledgeEntry $entry): RedirectResponse
    {
        try {
            Entries::addPhoto($entry, $request->file('photo'), $request->values(), $request->user('admin'));
        } catch (KnowledgeException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->to(route('admin.farm_knowledge.show', $entry).'#photos')->with('success', __('farm_knowledge.done.photo'));
    }

    public function removePhoto(Request $request, KnowledgeEntry $entry, string $photo): RedirectResponse
    {
        try {
            Entries::removePhoto($entry, $photo, $request->user('admin'));
        } catch (KnowledgeException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->to(route('admin.farm_knowledge.show', $entry).'#photos')->with('success', __('farm_knowledge.done.photo_gone'));
    }

    public function reports(Request $request): View
    {
        $done = $request->query('show') === KnowledgeReport::DONE;

        return view('farm_knowledge::admin.reports', [
            'reports' => KnowledgeReport::query()->with(['entry', 'business', 'doer'])->where('state', $done ? KnowledgeReport::DONE : KnowledgeReport::NEW)
                ->orderBy('created_at', $done ? 'desc' : 'asc')->orderBy('id')->paginate((int) KnowledgeSettings::get('per_page'))->withQueryString(),
            'done' => $done,
        ]);
    }

    public function reportDone(Request $request, KnowledgeReport $report): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']], attributes: ['note' => __('farm_knowledge.report.note')]);
        Reports::done($report, $data['note'] ?? null, $request->user('admin'));

        return redirect()->route('admin.farm_knowledge.reports')->with('success', __('farm_knowledge.done.report_done'));
    }

    public function settings(): View
    {
        return view('farm_knowledge::admin.settings', ['settings' => KnowledgeSettings::all()]);
    }

    public function saveSettings(KnowledgeSettingsRequest $request): RedirectResponse
    {
        KnowledgeSettings::save($request->values());

        return redirect()->route('admin.farm_knowledge.settings')->with('success', __('farm_knowledge.done.settings'));
    }

    private function tab(Builder $query, string $tab): Builder
    {
        $today = KnowledgeEntry::today();

        return match ($tab) {
            'published' => $query->fresh(),
            'due' => $query->fresh()->where('check_again_on', '<=', now('Asia/Dhaka')->addDays((int) KnowledgeSettings::get('remind_days'))->toDateString()),
            // Also what is over its day and not marked yet.
            'outdated' => $query->where(fn (Builder $q) => $q->where('state', KnowledgeEntry::OUTDATED)->orWhere(fn (Builder $p) => $p->where('state', KnowledgeEntry::PUBLISHED)->where('check_again_on', '<', $today))),
            default => $query->where('state', $tab),
        };
    }

    /** Name and post under which this person checked the last time, to fill in the form. @return array{name: ?string, post: ?string} */
    private function lastPost(string $userId): array
    {
        $last = KnowledgeEntry::query()->where('checked_by', $userId)->latest('checked_at')->first(['checker_name', 'checker_post']);

        return ['name' => $last->checker_name ?? auth('admin')->user()?->name, 'post' => $last?->checker_post];
    }
}
