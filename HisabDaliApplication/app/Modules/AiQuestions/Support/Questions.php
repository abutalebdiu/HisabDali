<?php

namespace App\Modules\AiQuestions\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ai\Support\AiGateway;
use App\Modules\AiQuestions\Models\AiQuestion;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * M36.04 Questions about the books of the open business; the only writer of
 * ai_questions.
 *
 *     ask()  → the AI (names and numbers masked by the gateway) picks one
 *              work of QuestionTools and says which words name the person,
 *              the product, the heading and the time; nothing else it says
 *              is read, so no figure can come from it;
 *     look() → permission and module → the names, in this business only →
 *              the figures (QuestionAnswers), read by the server;
 *     choose() → one of several that fit, with no second AI call.
 *
 * Added by hand (batch 16).
 */
final class Questions
{
    /** Feature switch and prompt key of the gateway. */
    public const FEATURE = 'question';

    public const PERMISSION = 'ai.assistant.question.create';

    /**
     * One question. Refused or failed calls leave no row; the message says why.
     *
     * @return array{question: ?AiQuestion, error: ?string}
     */
    public static function ask(Business $b, User $u, string $text, ?string $requestId): array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) BanglaInput::text($text)));
        $requestId = $requestId !== null && Str::isUuid($requestId) ? strtolower($requestId) : null;

        // Pressed twice: the same question, no second call.
        if (($old = self::asked($b, $u, $requestId)) !== null) {
            return ['question' => $old, 'error' => null];
        }

        $answer = AiGateway::complete($b, $u, self::FEATURE, self::FEATURE, ['text' => $text],
            ['json' => true, 'required_keys' => ['tool'], 'permission' => self::PERMISSION, 'client_request_id' => $requestId]);

        if (! $answer->ok) {
            return ['question' => null, 'error' => self::refusal((string) $answer->error, (string) $answer->message)];
        }

        [$tool, $args] = self::read((array) $answer->json, $text);
        $row = new AiQuestion;
        $row->forceFill([
            'business_id' => $b->getKey(), 'user_id' => $u->getKey(), 'ai_call_id' => $answer->callId, 'client_request_id' => $requestId,
            'question' => mb_substr($text, 0, 500), 'tool' => $tool, 'args' => $args, 'prompt_version' => $answer->promptVersion,
        ]);

        try {
            AiQuestion::query()->getConnection()->transaction(fn () => $row->save());
        } catch (UniqueConstraintViolationException) {
            $row = self::asked($b, $u, $requestId);
        }

        return ['question' => $row, 'error' => $row === null ? (string) __('ai_questions.again') : null];
    }

    /**
     * How a question stands now, with what this person may see now.
     *
     * @return array{state: string, kind?: string, words?: string, choices?: array<string, string>, answer?: array<string, mixed>}
     *                                                                                                                             state: none (not understood), module, forbidden, which (a name is
     *                                                                                                                             needed), no_match, choose, answer; kind: party, item or heading
     */
    public static function look(AiQuestion $question, Business $b, User $u): array
    {
        $tool = $question->tool;

        if (! QuestionTools::exists($tool) || (string) $question->business_id !== (string) $b->getKey()) {
            return ['state' => 'none'];
        }

        if (($why = QuestionTools::denial($b, $u, (string) $tool)) !== null) {
            return ['state' => $why];
        }

        // The whole answer from one moment of the books, in a transaction that cannot write.
        return ProfitService::snapshot(function () use ($question, $b, $u, $tool) {
            $args = array_intersect_key((array) $question->args, ['from' => 1, 'to' => 1]);

            foreach (QuestionTools::names((string) $tool) as $kind => $needed) {
                $found = self::name($question, $b, $kind, $needed);

                if (isset($found['state'])) {
                    return $found;
                }

                $args += $found;
            }

            return ['state' => 'answer', 'answer' => QuestionAnswers::of($b, $u, (string) $tool, $args)];
        });
    }

    /** The one they meant; only one that was offered. */
    public static function choose(AiQuestion $question, Business $b, User $u, string $id): bool
    {
        $now = self::look($question, $b, $u);

        if ($now['state'] !== 'choose' || ! isset($now['choices'][$id])) {
            return false;
        }

        $question->forceFill(['args' => [$now['kind'].'_id' => $id] + (array) $question->args])->save();

        return true;
    }

    public static function rate(AiQuestion $question, string $rating, ?string $note): void
    {
        $question->forceFill(['rating' => $rating, 'rating_note' => $rating === AiQuestion::BAD && filled($note) ? $note : null, 'rated_at' => now()])->save();
    }

    /** The person's own questions in this business, newest first. */
    public static function own(Business $b, User $u): Builder
    {
        return AiQuestion::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('user_id', $u->getKey())
            ->where('created_at', '>=', now()->subDays((int) AiQuestionSettings::get('history_days')))->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Daily: questions over the days they are kept. @return int deleted */
    public static function purge(): int
    {
        return \App\Support\Privacy\Retention::free(AiQuestion::query()->withoutGlobalScope('business'), 'ai_inputs', 'business_id', ['user_id'])->where('created_at', '<', \App\Support\Privacy\Retention::before('ai_inputs', now()->subDays((int) AiQuestionSettings::get('history_days'))))->delete();
    }

    /**
     * For the admin's quality page: numbers only, no words, names or businesses.
     *
     * @return array{total: array<string, int>, tools: array<string, array<string, int>>} each: asked, good, bad
     */
    public static function counts(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = AiQuestion::query()->withoutGlobalScope('business')->where('created_at', '>=', $from->startOfDay()->utc())->where('created_at', '<', $to->addDay()->startOfDay()->utc())
            ->toBase()->groupBy('tool')->orderByRaw('count(*) desc')->orderBy('tool')
            ->selectRaw("tool, count(*) as asked, count(*) filter (where rating = 'good') as good, count(*) filter (where rating = 'bad') as bad")->get();
        $tools = [];

        foreach ($rows as $row) {
            $tools[$row->tool ?? 'none'] = ['asked' => (int) $row->asked, 'good' => (int) $row->good, 'bad' => (int) $row->bad];
        }

        return ['total' => array_map(fn (string $k) => array_sum(array_column($tools, $k)), ['asked' => 'asked', 'good' => 'good', 'bad' => 'bad']), 'tools' => $tools];
    }

    // -------------------------------------------------------------- inside

    /** The gateway's own words speak of writing entries; a question has its own for most of them. */
    private static function refusal(string $error, string $message): string
    {
        return trans()->has('ai_questions.errors.'.$error) ? (string) __('ai_questions.errors.'.$error) : $message;
    }

    private static function asked(Business $b, User $u, ?string $requestId): ?AiQuestion
    {
        return $requestId === null ? null
            : AiQuestion::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('user_id', $u->getKey())->where('client_request_id', $requestId)->first();
    }

    /**
     * What is taken from the AI: one work of the list and the words for its
     * names. A work that is not there is "not understood"; everything else
     * it wrote is left out.
     *
     * @return array{0: ?string, 1: array<string, string>}
     */
    private static function read(array $json, string $text): array
    {
        $tool = is_string($json['tool'] ?? null) ? trim($json['tool']) : null;

        if (! QuestionTools::exists($tool)) {
            return [null, []];
        }

        $args = [];

        foreach (array_keys(QuestionTools::names($tool)) as $kind) {
            $words = is_string($json[$kind] ?? null) ? trim($json[$kind]) : '';

            if ($words !== '' && strtolower($words) !== 'null') {
                $args[$kind.'_words'] = mb_substr($words, 0, 100);
            }
        }

        if (QuestionTools::hasDays($tool)) {
            [$args['from'], $args['to']] = QuestionPeriods::resolve($text, is_string($json['period'] ?? null) ? trim($json['period']) : null);
        }

        return [$tool, $args];
    }

    /** One name of a question: ['party_id' => …], [] when none is needed, or the state that stops it. */
    private static function name(AiQuestion $question, Business $b, string $kind, bool $needed): array
    {
        $args = (array) $question->args;
        $id = $args[$kind.'_id'] ?? null;

        if (is_string($id) && QuestionNames::belongs($b, $kind, $id)) {
            return [$kind.'_id' => $id];
        }

        $words = $args[$kind.'_words'] ?? null;

        if ($words === null) {
            $id = QuestionNames::named($b, $kind, (string) $question->question);

            return $id !== null ? [$kind.'_id' => $id] : ($needed ? ['state' => 'which', 'kind' => $kind] : []);
        }

        $found = QuestionNames::find($b, $kind, $words);

        return match (true) {
            $found['id'] !== null => [$kind.'_id' => $found['id']],
            $found['choices'] !== [] => ['state' => 'choose', 'kind' => $kind, 'words' => $words, 'choices' => QuestionNames::labels($b, $kind, $found['choices'])],
            default => ['state' => 'no_match', 'kind' => $kind, 'words' => $words],
        };
    }
}
