{{-- M36.04 The box for a question, or why there is none. Needs $moduleOn, $consent, $remaining, $requestId, $max, $examples. Added by hand (batch 16). --}}
@php use App\Support\Display; @endphp
@if (! $moduleOn)
    <p class="card text-gray-700">{{ __('ai_questions.module_off') }}</p>
@elseif (! $consent)
    <div class="card space-y-2 text-gray-700">
        <p>{{ __('ai_questions.consent') }}</p>
        @if (Route::has('account.consents.index'))<a href="{{ route('account.consents.index') }}" class="btn-secondary">{{ __('ai_questions.give_consent') }}</a>@endif
    </div>
@else
    @include('ai_credits::partials.buy_hint', ['feature' => 'question'])
    <form method="POST" action="{{ route('panel.ai_questions.store') }}" class="card mt-2 space-y-3">
        @csrf
        <input type="hidden" name="client_request_id" value="{{ $requestId }}">
        <x-form.textarea name="text" :label="__('ai_questions.fields.text')" maxlength="{{ $max }}" required :help="__('ai_questions.text_help', ['max' => Display::number($max)])" />
        <button type="submit" class="btn-primary">{{ __('ai_questions.ask') }}</button>
        @if ($examples !== [])
            <div class="text-sm">
                <p class="mb-1 font-medium text-gray-600">{{ __('ai_questions.examples_title') }}</p>
                <div class="flex flex-wrap gap-2">
                    @foreach ($examples as $example)
                        <button type="button" data-example="{{ $example }}" title="{{ __('ai_questions.use') }}" class="rounded-full bg-gray-100 px-3 py-1 text-left text-gray-700 hover:bg-gray-200">{{ $example }}</button>
                    @endforeach
                </div>
            </div>
        @endif
        <div class="space-y-1 text-xs text-gray-500">
            @if ($remaining !== null)<p>{{ __('ai_questions.remaining', ['n' => Display::number($remaining)]) }}</p>@endif
            <p>{{ __('ai_questions.privacy') }}</p>
        </div>
    </form>
    <script>
        document.querySelectorAll('[data-example]').forEach((button) => button.addEventListener('click', () => {
            const box = document.querySelector('textarea[name="text"]');
            box.value = button.dataset.example;
            box.focus();
        }));
    </script>
@endif
