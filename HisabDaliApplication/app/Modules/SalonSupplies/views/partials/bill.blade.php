{{-- M42.05 On the page of a bill: what its services used up, or the question. Needs $bill. Added by hand (batch 26). --}}
@allowed('service.salon.supply.view')
    @php $salonUse = \App\Modules\SalonSupplies\Models\SalonUse::query()->where('salon_bill_id', $bill->getKey())->where('state', '<>', 'undone')->with(['lines.item.baseUnit', 'lines.item.packUnit', 'lines.unit', 'lines.service'])->first(); @endphp
    @if ($salonUse)
        <section class="card mb-4 max-w-2xl print:hidden" aria-labelledby="supplies-title"><h2 id="supplies-title" class="mb-2 font-semibold">{{ __($salonUse->isOpen() ? 'salon_supplies.ask_title' : 'salon_supplies.used_title') }}</h2>
            @if ($salonUse->isOpen() && \App\Support\Access\Access::allows('service.salon.supply.create'))@include('salon_supplies::partials.ask', ['use' => $salonUse, 'from' => 'bill'])
            @else @include('salon_supplies::partials.lines', ['use' => $salonUse]) @endif
            <p class="mt-2 text-sm"><a href="{{ route('panel.salon_supplies.show', $salonUse) }}" class="btn-link !px-0">{{ __('salon_supplies.more') }}</a></p></section>
    @endif
@endallowed
