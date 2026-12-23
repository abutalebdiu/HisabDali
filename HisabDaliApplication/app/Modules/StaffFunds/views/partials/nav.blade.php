{{-- M79.10 Links between the pages of tax, provident fund and gratuity. Needs $at. Added by hand (batch 26). --}}
@php
    $links = array_filter(['home' => 'panel.staff_funds.index', 'tax' => 'panel.staff_funds.tax.index', 'deposits' => 'panel.staff_funds.deposits.index', 'pf' => 'panel.staff_funds.pf.index', 'gratuity' => 'panel.staff_funds.gratuity.index',
        'settings' => \App\Support\Access\Access::allows('hr.fund.manage') ? 'panel.staff_funds.settings' : null]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('staff_funds.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('staff_funds.nav.'.$key) }}</a>
    @endforeach
</nav>
@error('fund')<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror
