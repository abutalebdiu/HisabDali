{{-- M36.04 Ask about the books, and one's own earlier questions. Added by hand (batch 16). --}}
@php use App\Modules\AiQuestions\Support\AiQuestionSettings; use App\Support\Display; @endphp
<x-layouts.panel :title="__('ai_questions.title')">
    <h1 class="text-xl font-semibold">{{ __('ai_questions.title') }}</h1>
    <p class="mb-4 mt-1 max-w-2xl text-sm text-gray-600">{{ __('ai_questions.intro') }}</p>

    @include('ai_questions::partials.ask')

    <section class="mt-6">
        <h2 class="font-semibold">{{ __('ai_questions.history.title') }}</h2>
        @if ($questions->isEmpty())
            <p class="mt-2 text-sm text-gray-600">{{ __('ai_questions.history.none') }}</p>
        @else
            <p class="mb-2 text-xs text-gray-500">{{ __('ai_questions.history.help', ['days' => Display::number((int) AiQuestionSettings::get('history_days'))]) }}</p>
            <ul class="space-y-2">
                @foreach ($questions as $row)
                    <li><a href="{{ route('panel.ai_questions.show', $row->id) }}" class="card block !p-3 hover:border-emerald-300">
                        <span class="block">{{ $row->question }}</span>
                        <span class="block text-xs text-gray-500">{{ Display::digits($row->created_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }} · {{ $row->tool ? __('ai_questions.tools.'.$row->tool) : __('ai_questions.history.no_tool') }}</span>
                    </a></li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $questions->links() }}</div>
        @endif
    </section>
</x-layouts.panel>
