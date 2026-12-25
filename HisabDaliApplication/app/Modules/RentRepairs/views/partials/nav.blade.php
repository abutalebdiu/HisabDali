{{-- M55.06 Repairs, costs, profit and taxes of the houses. Needs $at (repairs, costs, profit, taxes) and $may. Added by hand (batch 34). --}}
@php $links = array_filter(['repairs' => $may['repair'] ? 'panel.rent_repairs.index' : null, 'costs' => $may['repair'] ? 'panel.rent_costs.index' : null, 'profit' => $may['report'] ? 'panel.rent_profit.index' : null, 'taxes' => $may['tax'] ? 'panel.rent_taxes.index' : null]); @endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('rent_repairs.nav.costs') }}">
    @foreach ($links as $key => $to)<a href="{{ route($to) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('rent_repairs.nav.'.$key) }}</a>@endforeach
</nav>
@error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
