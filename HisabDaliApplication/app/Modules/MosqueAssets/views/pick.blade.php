{{-- M48.07 What is being added: four big buttons (/panel/mosque_assets/create). Added by hand (batch 30). --}}
<x-layouts.panel :title="__('mosque_assets.pick')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mosque_assets.index') }}" class="btn-link !px-0">← {{ __('mosque_assets.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('mosque_assets.pick') }}</h1>
    <ul class="grid max-w-3xl gap-3 sm:grid-cols-2">@foreach (\App\Modules\MosqueAssets\Models\MosqueAsset::TYPES as $type)<li><a href="{{ route('panel.mosque_assets.create', ['type' => $type]) }}" class="card block hover:border-emerald-400"><span class="block text-lg font-semibold">{{ __('mosque_assets.types.'.$type) }}</span><span class="text-sm text-gray-600">{{ __('mosque_assets.type_help.'.$type) }}</span></a></li>@endforeach</ul>
</x-layouts.panel>
