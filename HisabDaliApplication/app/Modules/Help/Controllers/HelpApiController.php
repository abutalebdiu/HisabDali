<?php

namespace App\Modules\Help\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Help\Models\Feedback;
use App\Modules\Help\Support\FeedbackError;
use App\Modules\Help\Support\Feedbacks;
use App\Modules\Help\Support\HelpCatalog;
use App\Modules\Help\Support\HelpSettings;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * M01.07 The phone app's endpoints (SRS §10), added by hand:
 *
 *   GET  bundle?since_version=17&cursor=   the help bundle (FR-M01.07-01..03)
 *   GET  feedback?limit=25&cursor=          "আমার মতামত" (FR-M01.07-16)
 *   POST feedback                           a message or an article vote (FR-08..12)
 *
 * Wired in the panel group today (/panel/api/help/bundle, /panel/api/feedback:
 * signed-in session with a business open), because the token API of the app
 * is not built yet. publicBundle() is the token-free twin for the public pages
 * PG-A01–A09; the lead adds it to routes/web.php as GET /help/bundle
 * (SHARED CHANGES). Errors use the SRS shape {"error": {code, message, fields}}.
 */
class HelpApiController extends Controller
{
    public function bundle(Request $request): JsonResponse
    {
        return $this->bundleFor($request, false);
    }

    public function publicBundle(Request $request): JsonResponse
    {
        return $this->bundleFor($request, true);
    }

    public function index(Request $request): JsonResponse
    {
        $limit = (int) ($request->query('limit') ?? HelpSettings::get('feedback.api_limit'));
        $limit = max(1, min($limit, (int) HelpSettings::get('feedback.api_max_limit')));
        $offset = ctype_digit((string) $request->query('cursor')) ? (int) $request->query('cursor') : 0;
        $chars = (int) HelpSettings::get('feedback.preview_chars');

        $rows = Feedback::query()->messages()->where('user_id', $request->user()->getKey())
            ->orderByDesc('created_at')->orderByDesc('id')
            ->skip($offset)->take($limit + 1)->get();

        return response()->json([
            'items' => $rows->take($limit)->map(fn (Feedback $f) => [
                'id' => (string) $f->id,
                'category' => $f->category,
                'message_preview' => $f->preview($chars),
                'status' => $f->status,
                'reply_text' => $f->reply_text,
                'replied_at' => $f->replied_at?->toIso8601String(),
                'created_at' => $f->created_at?->toIso8601String(),
            ])->values()->all(),
            'next_cursor' => $rows->count() > $limit ? (string) ($offset + $limit) : null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        try {
            if ($request->input('category') === Feedback::VOTE) {
                return $this->vote($request);
            }

            $data = $this->feedbackData($request);
            [$feedback, $replayed] = Feedbacks::send($request->user(), $data);
        } catch (FeedbackError $e) {
            return response()->json($e->toArray(), $e->status());
        }

        $body = ['id' => (string) $feedback->id, 'status' => $feedback->status, 'created_at' => $feedback->created_at?->toIso8601String()];

        return $replayed
            ? response()->json($body + ['meta' => ['replayed' => true]], 200)
            : response()->json($body, 201);
    }

    private function vote(Request $request): JsonResponse
    {
        $fields = [];

        if (! $this->isUuid($request->input('id'))) {
            $fields['id'] = __('feedback.api.id');
        }

        if (! $this->isUuid($request->input('help_article_id'))) {
            $fields['help_article_id'] = __('feedback.vote_no_article');
        }

        // JSON true or false only [PROPOSED].
        if (! is_bool($request->input('helpful'))) {
            $fields['helpful'] = __('feedback.api.boolean');
        }

        $this->failIf($fields);

        [$vote, $created] = Feedbacks::vote($request->user(), [
            'id' => $request->input('id'),
            'help_article_id' => $request->input('help_article_id'),
            'helpful' => $request->input('helpful'),
            'device_time' => $this->time($request->input('device_time')),
        ]);

        return response()->json(['id' => (string) $vote->id, 'helpful' => $vote->helpful], $created ? 201 : 200);
    }

    /** Checks the SRS field table "Feedback" and returns the data for Feedbacks::send(). */
    private function feedbackData(Request $request): array
    {
        $fields = [];
        [$min, $max] = HelpSettings::range('feedback.message');
        $message = BanglaInput::text($request->input('message'));
        $rating = $request->input('rating');
        $build = $request->header('X-App-Build', $request->input('app_build'));
        $build = is_numeric(BanglaInput::digits($build)) ? (int) BanglaInput::digits($build) : null;
        $diagnostics = $request->input('diagnostics', []);
        $deviceTime = $this->time($request->input('device_time'));

        if (! $this->isUuid($request->input('id'))) {
            $fields['id'] = __('feedback.api.id');
        }

        if (! in_array($request->input('category'), Feedback::CATEGORIES, true)) {
            $fields['category'] = __('feedback.api.category');
        }

        if (! is_string($message) || mb_strlen($message) < $min || mb_strlen($message) > $max) {
            $fields['message'] = __('feedback.api.message', ['min' => $min, 'max' => $max]);
        }

        if ($rating !== null && (! is_int($rating) || $rating < 1 || $rating > 5)) {
            $fields['rating'] = __('feedback.api.rating');
        }

        foreach (['callback_requested', 'include_diagnostics'] as $flag) {
            if ($request->has($flag) && ! is_bool($request->input($flag))) {
                $fields[$flag] = __('feedback.api.boolean');
            }
        }

        if (! is_array($diagnostics)) {
            $fields['diagnostics'] = __('feedback.api.diagnostics');
        } elseif (($unknown = Feedbacks::unknownDiagnostics($diagnostics)) !== []) {
            $fields['diagnostics'] = __('feedback.api.diagnostics_keys', ['keys' => implode(', ', $unknown)]);
        }

        if ($request->filled('screen_key') && ! preg_match('/^PG-[AW]\d{2}$/', (string) $request->input('screen_key'))) {
            $fields['screen_key'] = __('feedback.api.screen_key');
        }

        if ($request->filled('module_key') && ! preg_match('/^[a-z][a-z0-9_.]{2,59}$/', (string) $request->input('module_key'))) {
            $fields['module_key'] = __('feedback.api.module_key');
        }

        if ($request->filled('business_id') && ! $this->isUuid($request->input('business_id'))) {
            $fields['business_id'] = __('feedback.api.id');
        }

        if ($deviceTime === null) {
            $fields['device_time'] = __('feedback.api.device_time');
        }

        if ($build === null || $build < 1 || $build > (int) HelpSettings::get('help.max_app_build')) {
            $fields['app_build'] = __('feedback.api.app_build');
        }

        $this->failIf($fields);

        return [
            'id' => (string) $request->input('id'),
            'category' => $request->input('category'),
            'message' => $message,
            'rating' => $rating,
            'callback_requested' => (bool) $request->input('callback_requested', false),
            'include_diagnostics' => (bool) $request->input('include_diagnostics', true),
            'diagnostics' => (array) $diagnostics,
            'screen_key' => $request->input('screen_key') ?: null,
            'module_key' => $request->input('module_key') ?: null,
            'business_id' => $request->input('business_id') ?: null,
            'device_time' => $deviceTime,
            'app_build' => $build,
        ];
    }

    private function bundleFor(Request $request, bool $publicOnly): JsonResponse
    {
        $since = $request->query('since_version');

        if ($since !== null && ! ctype_digit((string) $since)) {
            return response()->json((new FeedbackError('VALIDATION_FAILED', __('feedback.api.since_version'), ['since_version' => __('feedback.api.since_version')]))->toArray(), 422);
        }

        return response()->json(HelpCatalog::bundle((int) $since, $request->query('cursor'), $publicOnly));
    }

    /** @param array<string, string> $fields */
    private function failIf(array $fields): void
    {
        if ($fields !== []) {
            throw new FeedbackError('VALIDATION_FAILED', __('feedback.api.invalid'), $fields);
        }
    }

    private function isUuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }

    /** ISO 8601 with offset (BR-DATE-01 does not apply), or null. */
    private function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+\-]\d{2}:\d{2})$/', $value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
