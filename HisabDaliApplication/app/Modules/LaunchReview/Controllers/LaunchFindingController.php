<?php

namespace App\Modules\LaunchReview\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LaunchReview\Models\LaunchFinding;
use App\Modules\LaunchReview\Requests\FindingRequest;
use App\Modules\LaunchReview\Requests\NoteRequest;
use App\Modules\LaunchReview\Support\LaunchChecks;
use App\Modules\LaunchReview\Support\LaunchException;
use App\Modules\LaunchReview\Support\LaunchFindings;
use App\Modules\LaunchReview\Support\LaunchSettings;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** M26.05 /admin/launch_review/findings: what is not right, how bad, whose work, until when, and how it was closed. Added by hand (batch 18). */
class LaunchFindingController extends Controller
{
    public function index(Request $request): View
    {
        $pick = fn (string $key, array $of) => in_array($request->query($key), $of, true) ? (string) $request->query($key) : null;
        $show = $pick('show', ['fixed', 'accepted', 'all']) ?? 'open';
        $severity = $pick('severity', LaunchFinding::SEVERITIES);
        $area = $pick('area', array_keys(LaunchChecks::AREAS));

        return view('launch_review::admin.findings', [
            'show' => $show, 'severity' => $severity, 'area' => $area,
            'findings' => LaunchFinding::query()->with('owner')->when($show === 'open', fn ($q) => $q->stillOpen())->when(in_array($show, ['fixed', 'accepted'], true), fn ($q) => $q->where('state', $show))
                ->when($severity, fn ($q) => $q->where('severity', $severity))->when($area, fn ($q) => $q->where('area', $area))->worstFirst()->paginate((int) LaunchSettings::get('per_page'))->withQueryString(),
        ]);
    }

    public function show(string $finding): View
    {
        return view('launch_review::admin.finding', ['finding' => LaunchFinding::query()->with(['owner', 'fixer', 'closer'])->findOrFail($finding), 'owners' => LaunchFindings::owners(), 'me' => $this->me()]);
    }

    public function create(): View
    {
        return view('launch_review::admin.finding_form', ['owners' => LaunchFindings::owners(), 'me' => $this->me()]);
    }

    public function store(FindingRequest $request): RedirectResponse
    {
        try {
            $row = LaunchFindings::write($request->validated() + ['due_on' => null], $this->me());
        } catch (LaunchException $e) {
            return redirect()->route('admin.launch_review.findings.create')->withInput()->withErrors(['owner_id' => $e->userMessage()]);
        }

        return redirect()->route('admin.launch_review.findings.show', $row)->with('success', __('launch_review.done.found', ['number' => $row->number]));
    }

    public function update(FindingRequest $request, string $finding): RedirectResponse
    {
        return $this->act($finding, fn (LaunchFinding $row) => LaunchFindings::change($row, $request->validated()), 'changed');
    }

    public function step(NoteRequest $request, string $finding, string $step): RedirectResponse
    {
        return $this->act($finding, fn (LaunchFinding $row) => LaunchFindings::$step($row, (string) $request->validated('note'), $this->me()), $step);
    }

    public function accept(NoteRequest $request, string $finding): RedirectResponse
    {
        return $this->act($finding, fn (LaunchFinding $row) => LaunchFindings::accept($row, (string) $request->validated('note'), $this->me()), 'accept');
    }

    private function me(): string
    {
        return (string) Auth::guard('admin')->id();
    }

    private function act(string $id, Closure $do, string $done): RedirectResponse
    {
        $row = LaunchFinding::query()->findOrFail($id);
        $to = redirect()->route('admin.launch_review.findings.show', $row);

        try {
            $do($row);
        } catch (LaunchException $e) {
            return $to->withInput()->withErrors(['finding' => $e->userMessage()]);
        }

        return $to->with('success', __('launch_review.done.'.$done));
    }
}
