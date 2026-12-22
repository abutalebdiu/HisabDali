<?php

namespace App\Modules\LaunchReview\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\LaunchReview\Models\LaunchFinding;
use App\Modules\LaunchReview\Models\LaunchReview;
use App\Modules\LaunchReview\Requests\CodeRequest;
use App\Modules\LaunchReview\Requests\PointRequest;
use App\Modules\LaunchReview\Support\LaunchException;
use App\Modules\LaunchReview\Support\LaunchReviews;
use App\Modules\LaunchReview\Support\LaunchSettings;
use App\Modules\LaunchReview\Support\ShopDoor;
use App\Modules\SystemHealth\Support\StepUp;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** M26.05 /admin/launch_review: the review area by area, the two signatures, the shop's door and the settings. Added by hand (batch 18). */
class LaunchReviewController extends Controller
{
    public function index(): View
    {
        $review = LaunchReviews::running();
        $door = ShopDoor::row();

        return view('launch_review::admin.index', [
            'review' => $review?->load(['starter', 'firstSigner', 'secondSigner', 'points.user']),
            'missing' => $review === null || $review->passed_at !== null ? [] : LaunchReviews::missing($review),
            'passes' => LaunchReviews::passes(), 'passed' => LaunchReviews::passed(),
            'counts' => LaunchFinding::query()->stillOpen()->selectRaw('severity, count(*) AS n')->groupBy('severity')->pluck('n', 'severity')->all(),
            'door' => $door + ['name' => $door['by'] === null ? null : User::query()->whereKey($door['by'])->value('name')],
            'past' => LaunchReview::query()->with(['firstSigner', 'secondSigner'])->when($review, fn ($q) => $q->whereKeyNot($review->getKey()))->orderByDesc('created_at')->paginate((int) LaunchSettings::get('per_page')),
        ]);
    }

    public function show(string $review): View
    {
        return view('launch_review::admin.show', ['review' => LaunchReview::query()->with(['starter', 'firstSigner', 'secondSigner', 'points.user'])->findOrFail($review)]);
    }

    public function start(): RedirectResponse
    {
        return $this->attempt(fn () => LaunchReviews::start($this->me()), 'started');
    }

    public function check(): RedirectResponse
    {
        return $this->attempt(fn () => LaunchReviews::check($this->me()), 'checked');
    }

    public function point(PointRequest $request): RedirectResponse
    {
        $data = $request->validated();

        return $this->attempt(fn () => LaunchReviews::point($data['point'], $data['ok'] === '1', $data['note'], $this->me()), 'point', '#point-'.$data['point']);
    }

    public function sign(CodeRequest $request): RedirectResponse
    {
        return $this->withCode($request, fn () => LaunchReviews::sign($this->me()), 'signed');
    }

    public function end(CodeRequest $request): RedirectResponse
    {
        return $this->withCode($request, fn () => LaunchReviews::end((string) $request->validated('reason'), $this->me()), 'ended');
    }

    public function shop(CodeRequest $request): RedirectResponse
    {
        return $this->withCode($request, fn () => ShopDoor::set((string) $request->validated('state'), (string) $request->validated('reason'), $this->me()), 'shop');
    }

    public function settings(): View
    {
        return view('launch_review::admin.settings', ['settings' => LaunchSettings::all()]);
    }

    public function saveSettings(CodeRequest $request): RedirectResponse
    {
        return $this->withCode($request, fn () => LaunchSettings::save(array_map(intval(...), $request->safe()->only(array_keys(LaunchSettings::EDITABLE))), (string) $request->validated('reason')), 'settings', 'admin.launch_review.settings');
    }

    private function me(): string
    {
        return (string) Auth::guard('admin')->id();
    }

    private function withCode(CodeRequest $request, Closure $do, string $done, string $to = 'admin.launch_review.index'): RedirectResponse
    {
        if (! StepUp::verify(Auth::guard('admin')->user(), (string) $request->validated('code'))) {
            return redirect()->route($to)->withErrors(['code' => __('system_health.restore_errors.step_up')])->withInput($request->except('code'));
        }

        return $this->attempt($do, $done, to: $to);
    }

    private function attempt(Closure $do, string $done, string $fragment = '', string $to = 'admin.launch_review.index'): RedirectResponse
    {
        try {
            $do();
        } catch (LaunchException $e) {
            return redirect()->route($to)->withErrors(['review' => $e->userMessage()])->withInput(request()->except('code'));
        }

        return redirect()->to(route($to).$fragment)->with('success', __('launch_review.done.'.$done));
    }
}
