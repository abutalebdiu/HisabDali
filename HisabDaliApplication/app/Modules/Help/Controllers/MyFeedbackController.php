<?php

namespace App\Modules\Help\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Help\Models\Feedback;
use App\Modules\Help\Requests\FeedbackRequest;
use App\Modules\Help\Support\FeedbackError;
use App\Modules\Help\Support\Feedbacks;
use App\Modules\Help\Support\HelpSettings;
use App\Modules\Help\Support\Screens;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M01.07 Feedback in the web panel: "মতামত পাঠান" (also reached as
 * "সমস্যা জানান" from a page's help link, which fills the page and module)
 * and "আমার মতামত" with the replies (FR-M01.07-08, -16). Added by hand.
 *
 * What the server adds by itself, and nothing else: the page and module of
 * the link, the open business (dropped if the person is no longer a member),
 * the time, and — only when "ফোনের তথ্যও পাঠান" stays ticked — the page
 * language as the one diagnostics key the web has (BR-M01.07-05: no
 * amounts, names or entry contents). The web has no app build.
 * Stand-in: no photo or screenshot (OI-136 recommends none in R1).
 */
class MyFeedbackController extends Controller
{
    public function index(Request $request): View
    {
        $feedback = Feedback::query()->messages()
            ->where('user_id', $request->user()->getKey())
            ->orderByDesc('created_at')
            ->paginate((int) HelpSettings::get('feedback.per_page'));

        return view('help::my_feedback.index', ['feedback' => $feedback]);
    }

    public function create(Request $request): View
    {
        $screen = is_string($request->query('screen')) && Screens::valid(strtoupper($request->query('screen'))) ? strtoupper($request->query('screen')) : null;
        $module = is_string($request->query('module')) && preg_match('/^[a-z][a-z0-9_.]{2,59}$/', $request->query('module')) ? $request->query('module') : null;
        $category = in_array($request->query('category'), Feedback::CATEGORIES, true) ? $request->query('category') : null;

        return view('help::my_feedback.create', [
            'screen' => $screen,
            'module' => $module,
            'category' => $category,
            'diagnostics' => $this->diagnostics(),
            'leftToday' => max(0, (int) HelpSettings::get('feedback.max_per_user_day') - Feedbacks::sentToday($request->user())),
        ]);
    }

    public function store(FeedbackRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            Feedbacks::send($request->user(), [
                'category' => $data['category'],
                'message' => $data['message'],
                'rating' => $data['rating'] ?? null,
                'callback_requested' => (bool) ($data['callback_requested'] ?? false),
                'include_diagnostics' => $request->boolean('include_diagnostics'),
                'diagnostics' => $this->diagnostics(),
                'screen_key' => $data['screen_key'] ?? null,
                'module_key' => $data['module_key'] ?? null,
                'business_id' => CurrentBusiness::id(),
                'device_time' => now(),
                'app_build' => null,
            ]);
        } catch (FeedbackError $e) {
            $message = $e->errorCode === 'RATE_LIMITED' ? __('feedback.daily_limit_web') : $e->getMessage();

            return back()->withInput()->with('error', $message);
        }

        return redirect()->route('panel.feedback.index')->with('success', __('feedback.sent'));
    }

    /** The diagnostics the web can send: the page language only. @return array<string, mixed> */
    private function diagnostics(): array
    {
        return Feedbacks::cleanDiagnostics(['locale' => app()->getLocale()]);
    }
}
