{{-- M52.03 First step of a new saving: which kind. Added by hand (batch 32). --}}
<x-layouts.panel :title="__('home_savings.new')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.home_savings.index') }}" class="btn-link !px-0">← {{ __('home_savings.title') }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('home_savings.new') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __('home_savings.choose') }}</p>
    <div class="grid max-w-2xl gap-3 sm:grid-cols-2">@foreach (\App\Modules\HomeSavings\Models\HomeSaving::KINDS as $kind)
        <a href="{{ route('panel.home_savings.create', ['kind' => $kind]) }}" class="card block hover:bg-gray-50"><span class="block text-lg font-semibold text-emerald-800">{{ __('home_savings.kinds.'.$kind) }}</span><span class="block text-sm text-gray-600">{{ __('home_savings.kind_text.'.$kind) }}</span></a>
    @endforeach</div>
</x-layouts.panel>
