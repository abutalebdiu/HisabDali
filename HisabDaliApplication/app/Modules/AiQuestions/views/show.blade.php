{{-- M36.04 One question and its answer, worked out now. $now: Questions::look(). Added by hand (batch 16). --}}
@php
    use App\Modules\AiQuestions\Support\AiQuestionSettings; use App\Support\Display;
    $answer = $now['answer'] ?? null;
    $money = ['amount', 'qty', 'count', 'level'];
@endphp
<x-layouts.panel :title="__('ai_questions.title')">
    <a href="{{ route('panel.ai_questions.index') }}" class="btn-link !px-0 text-sm">← {{ __('ai_questions.title') }}</a>
    <h1 class="mb-3 mt-1 max-w-2xl text-xl font-semibold">{{ $question->question }}</h1>

    <section class="card mb-6 max-w-2xl" aria-label="{{ __('ai_questions.answer.title') }}">
        @if ($answer !== null)
            <p class="text-lg font-medium" data-answer>{{ $answer['text'] }}</p>
            @foreach ($answer['notes'] as $note)<p class="mt-1 text-sm text-gray-600">{{ $note }}</p>@endforeach
            @if ($answer['rows'] !== [])
                <div class="mt-3 overflow-x-auto">
                    <table class="table">
                        <thead><tr>@foreach ($answer['columns'] as $key => $label)<th @class(['!text-right' => in_array($key, $money, true)])>{{ $label }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($answer['rows'] as $row)
                                <tr>@foreach (array_keys($answer['columns']) as $key)<td @class(['whitespace-nowrap text-right' => in_array($key, $money, true)])>{{ $row[$key] ?? '' }}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($answer['links'] !== [])
                <p class="mt-3 flex flex-wrap items-center gap-2 text-sm"><span class="text-gray-600">{{ __('ai_questions.answer.check') }}:</span>
                    @foreach ($answer['links'] as $link)<a href="{{ $link['url'] }}" class="btn-secondary !py-1.5">{{ $link['label'] }}</a>@endforeach</p>
            @endif
            <p class="mt-3 text-xs text-gray-500">{{ __('ai_questions.answer.at', ['time' => Display::digits(now('Asia/Dhaka')->format('d-m-Y H:i'))]) }} · {{ __('ai_questions.answer.from_books') }}</p>
        @elseif ($now['state'] === 'choose')
            <p class="font-medium">{{ __('ai_questions.choose.'.$now['kind'], ['words' => $now['words']]) }}</p>
            <form method="POST" action="{{ route('panel.ai_questions.choose', $question->id) }}" class="mt-3 flex flex-wrap gap-2">
                @csrf
                @foreach ($now['choices'] as $id => $label)<button type="submit" name="id" value="{{ $id }}" class="btn-secondary">{{ $label }}</button>@endforeach
            </form>
        @elseif (in_array($now['state'], ['which', 'no_match'], true))
            <p>{{ __('ai_questions.'.$now['state'].'.'.$now['kind'], ['words' => $now['words'] ?? '']) }}</p>
        @else
            <p>{{ __('ai_questions.states.'.$now['state'], ['what' => __('ai_questions.tools.'.($question->tool ?? 'none'))]) }}</p>
        @endif
    </section>

    <section class="mb-6 max-w-2xl text-sm">
        @if ($question->rating !== null)
            <p class="text-gray-600">{{ __('ai_questions.rating.was_'.$question->rating) }} @if ($question->rating_note)<span class="block">{{ $question->rating_note }}</span>@endif</p>
        @else
            <p class="mb-2 font-medium">{{ __('ai_questions.rating.question') }}</p>
            <div class="flex flex-wrap items-start gap-3">
                <form method="POST" action="{{ route('panel.ai_questions.rate', $question->id) }}">@csrf <button type="submit" name="rating" value="good" class="btn-secondary">{{ __('ai_questions.rating.good') }}</button></form>
                <details @if ($errors->has('note')) open @endif>
                    <summary class="btn-secondary cursor-pointer">{{ __('ai_questions.rating.bad') }}</summary>
                    <form method="POST" action="{{ route('panel.ai_questions.rate', $question->id) }}" class="mt-2 space-y-2">
                        @csrf
                        <input type="hidden" name="rating" value="bad">
                        <x-form.text name="note" :label="__('ai_questions.fields.note')" maxlength="{{ AiQuestionSettings::get('note_max') }}" />
                        <button type="submit" class="btn-secondary">{{ __('ai_questions.rating.send') }}</button>
                    </form>
                </details>
            </div>
            <p class="mt-2 text-xs text-gray-500">{{ __('ai_questions.rating.help') }}</p>
        @endif
    </section>

    <h2 class="mb-2 font-semibold">{{ __('ai_questions.ask_again') }}</h2>
    @include('ai_questions::partials.ask')
</x-layouts.panel>
