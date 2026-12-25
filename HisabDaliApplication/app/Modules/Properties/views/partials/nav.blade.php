{{-- M55.01 The pages of a landlord. Needs $at (houses, units, tenants, many, away, papers) and $may. Added by hand (batch 33). --}}
@php $links = array_filter(['houses' => $may['unit'] ? 'panel.rent_houses.index' : null, 'units' => $may['unit'] ? 'panel.rent_units.index' : null, 'tenants' => $may['tenant'] ? 'panel.rent_tenants.index' : null, 'many' => $may['unit_manage'] ? 'panel.rent_units.many' : null, 'papers' => $may['papers'] ? 'panel.rent_tenants.old_papers' : null, 'away' => $may['unit'] ? 'panel.rent_houses.away' : null]); @endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('rent_houses.title') }}">
    @foreach ($links as $key => $to)<a href="{{ route($to) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('rent_houses.nav.'.$key) }}</a>@endforeach
</nav>
@error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
