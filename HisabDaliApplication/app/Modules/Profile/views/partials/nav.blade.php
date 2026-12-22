{{--
    M01.03 / M01.04 Links between the person's profile pages on the website. Added by hand.
    $active: profile, addresses (M03.10, batch 13), businesses or summary.
--}}
@php
    $links = [
        'profile' => 'account.profile.edit',
        'addresses' => 'account.addresses.index',
        'businesses' => 'account.businesses.index',
        'summary' => 'account.businesses.summary',
    ];
@endphp
<nav class="flex gap-2 overflow-x-auto text-sm" aria-label="{{ __('profile.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @class(['whitespace-nowrap rounded-full px-4 py-2 font-medium', 'bg-emerald-600 text-white' => ($active ?? '') === $key, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => ($active ?? '') !== $key])
           @if (($active ?? '') === $key) aria-current="page" @endif>{{ __('profile.links.'.$key) }}</a>
    @endforeach
</nav>
@if (session('error'))
    <p class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ session('error') }}</p>
@endif
