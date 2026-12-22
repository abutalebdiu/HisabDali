{{-- M32.07 The credit book of the business (panel). Added by hand. --}}
<x-layouts.panel :title="__('ai_credits.book.title')">
    <a href="{{ route('panel.ai_credits.index') }}" class="btn-link !px-0">← {{ __('ai_credits.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1">{{ __('ai_credits.book.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('ai_credits.book.intro', ['count' => \App\Support\Display::quantity($balance)]) }}</p>

    @include('ai_credits::partials.entries', ['entries' => $entries])
</x-layouts.panel>
