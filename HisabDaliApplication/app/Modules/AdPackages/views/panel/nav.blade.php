{{-- M80.12 The pages of the business's package of ads in one row. Needs $active. Added by hand (batch 22). --}}
<nav class="-mx-1 mb-4 flex gap-1 overflow-x-auto px-1" aria-label="{{ __('ad_package.title') }}">
    @foreach (['index', 'ads', 'stats', 'shop'] as $key)
        <a href="{{ route('panel.ad_package.'.$key) }}" @if ($active === $key) aria-current="page" @endif
           @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-emerald-50 font-medium text-emerald-800' => $active === $key, 'text-gray-600 hover:bg-gray-100' => $active !== $key])>{{ __('ad_package.nav.'.$key) }}</a>
    @endforeach
</nav>
