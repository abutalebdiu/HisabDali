{{-- M40.02 Links between the pages of fuel. Needs $at (index, month, rounds, drivers, pumps, settings). Added by hand (batch 25). --}}
@php $links = ['index' => __('fuel_logs.nav.index'), 'month' => __('fuel_logs.nav.month'), 'rounds' => __('fuel_logs.nav.rounds'), 'drivers' => __('fuel_logs.nav.drivers'), 'pumps' => __('fuel_logs.nav.pumps')] + (\App\Support\Access\Access::allows('transport.fleet.fuel.manage') ? ['settings' => __('fuel_logs.nav.settings')] : []); @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('fuel_logs.title') }}">
    @foreach ($links as $key => $label)
        <a href="{{ route('panel.fuel_logs.'.$key) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ $label }}</a>
    @endforeach
</nav>
