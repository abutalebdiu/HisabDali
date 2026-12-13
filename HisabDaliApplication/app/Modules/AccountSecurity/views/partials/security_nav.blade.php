{{--
    M01.05, M01.06, M26.04 Links between the person's security pages (PG-A60 → নিরাপত্তা on the website).
    Added by hand. A link shows only when its route is loaded. $active: devices, mobile, consents or delete.
--}}
@php
    $links = [
        'devices' => 'account.devices.index',
        'mobile' => 'account.mobile.edit',
        'consents' => 'account.consents.index',
        'my_data' => 'account.data_exports.index',
        'delete' => 'account.deletion.show',
    ];
@endphp
<nav class="flex gap-2 overflow-x-auto text-sm" aria-label="{{ __('devices.links.title') }}">
    @foreach ($links as $key => $route)
        @if (Route::has($route))
            <a href="{{ route($route) }}" @class(['whitespace-nowrap rounded-full px-4 py-2 font-medium', 'bg-emerald-600 text-white' => ($active ?? '') === $key, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => ($active ?? '') !== $key])
               @if (($active ?? '') === $key) aria-current="page" @endif>{{ __('devices.links.'.$key) }}</a>
        @endif
    @endforeach
</nav>
