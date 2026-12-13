{{-- A panel menu whose pages come in a later step. --}}
<x-layouts.panel :title="$label">
    <div class="card max-w-xl mx-auto text-center py-10">
        <span class="mx-auto h-14 w-14 rounded-2xl bg-emerald-50 text-emerald-700 grid place-items-center">@include('site.partials.icon', ['name' => 'sparkle', 'class' => 'h-7 w-7'])</span>
        <h1 class="mt-4 text-xl font-semibold">{{ __('panel.soon.title', ['name' => $label]) }}</h1>
        <p class="mt-2 text-gray-600">{{ __('panel.soon.body') }}</p>
        <a href="{{ route('panel.home') }}" class="btn-primary mt-6">{{ __('panel.soon.back') }}</a>
    </div>
</x-layouts.panel>
