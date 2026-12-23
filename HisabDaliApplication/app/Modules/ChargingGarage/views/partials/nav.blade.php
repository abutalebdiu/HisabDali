{{-- M40.04 Links between the pages of the garage. Needs $at (key of the page). Added by hand (batch 26). --}}
@php
    $setup = \App\Support\Access\Access::allows('transport.charging.setup.manage');
    $links = ['index' => 'index', 'bills' => 'bills', 'dues' => 'dues', 'vehicles' => 'vehicles.index', 'logs' => 'logs', 'month' => 'month'] + ($setup ? ['power' => 'power', 'rates' => 'rates', 'settings' => 'settings'] : []);
@endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 text-sm sm:flex-wrap print:hidden" aria-label="{{ __('charging.title') }}">
    @foreach ($links as $key => $route)<a href="{{ route('panel.charging.'.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['shrink-0 rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('charging.nav.'.$key) }}</a>@endforeach
</nav>
