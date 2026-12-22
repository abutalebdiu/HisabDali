<?php

namespace App\Modules\AiQuestions\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ai\Support\AiUsage;
use App\Modules\AiQuestions\Models\AiQuestion;
use App\Modules\AiQuestions\Requests\AiQuestionRatingRequest;
use App\Modules\AiQuestions\Requests\AiQuestionRequest;
use App\Modules\AiQuestions\Support\AiQuestionSettings;
use App\Modules\AiQuestions\Support\Questions;
use App\Modules\AiQuestions\Support\QuestionTools;
use App\Modules\Privacy\Support\Consents;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M36.04 Ask about the books of the open business (/panel/ai_questions), the answer, and one's own earlier questions. Reads only. Added by hand (batch 16). */
class AiQuestionController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();

        return view('ai_questions::index', $this->form($request) + [
            'questions' => Questions::own($business, $this->user($request))->paginate((int) AiQuestionSettings::get('per_page')),
        ]);
    }

    public function store(AiQuestionRequest $request): RedirectResponse
    {
        $result = Questions::ask(CurrentBusiness::get(), $this->user($request), (string) $request->validated('text'), $request->validated('client_request_id'));

        return $result['question'] === null ? redirect()->route('panel.ai_questions.index')->withInput()->with('error', $result['error'])
            : redirect()->route('panel.ai_questions.show', $result['question']->id);
    }

    public function show(Request $request, string $aiQuestion): View
    {
        $question = $this->own($request, $aiQuestion);

        return view('ai_questions::show', $this->form($request) + ['question' => $question, 'now' => Questions::look($question, CurrentBusiness::get(), $this->user($request))]);
    }

    public function choose(Request $request, string $aiQuestion): RedirectResponse
    {
        $question = $this->own($request, $aiQuestion);
        $id = $request->input('id');
        $done = is_string($id) && Questions::choose($question, CurrentBusiness::get(), $this->user($request), $id);

        return redirect()->route('panel.ai_questions.show', $question->id)->with($done ? [] : ['error' => __('ai_questions.choose.gone')]);
    }

    public function rate(AiQuestionRatingRequest $request, string $aiQuestion): RedirectResponse
    {
        $question = $this->own($request, $aiQuestion);
        Questions::rate($question, (string) $request->validated('rating'), $request->validated('note'));

        return redirect()->route('panel.ai_questions.show', $question->id)->with('success', __('ai_questions.rating.thanks'));
    }

    // -------------------------------------------------------------- inside

    /** What the box for a question needs. @return array<string, mixed> */
    private function form(Request $request): array
    {
        $business = CurrentBusiness::get();
        $user = $this->user($request);

        return [
            'moduleOn' => AiUsage::moduleOn($business),
            'consent' => Consents::allowsAi($user),
            'remaining' => rescue(fn () => AiUsage::remaining($business), null, false),
            'requestId' => (string) Str::uuid(),
            'max' => (int) AiQuestionSettings::get('max_chars'),
            'examples' => QuestionTools::examples($business, $user),
        ];
    }

    /** One's own question in the open business; nobody else's, not even for the owner. */
    private function own(Request $request, string $id): AiQuestion
    {
        return Questions::own(CurrentBusiness::get(), $this->user($request))->whereKey($id)->firstOrFail();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
