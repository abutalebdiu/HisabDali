{{-- M76.02 Seen, but no fee written (/panel/chamber_fees/unpaid). Needs $serials, $days. Added by hand (batch 44). --}}
@php use App\Modules\ChamberSerials\Support\Hours; use App\Support\Display; @endphp
<x-layouts.panel :title="__('chamber_fees.nav.unpaid')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('chamber_fees.nav.unpaid') }}</h1>
    @include('chamber_fees::partials.nav', ['at' => 'unpaid'])
    @include('chamber_places::partials.choose', ['all' => true, 'closed' => true])
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('chamber_fees.unpaid.help', ['n' => Display::number($days)]) }}</p>
    @if ($serials->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('chamber_fees.unpaid.none') }}</p>@else
        <ul class="card max-w-2xl divide-y divide-gray-100 !p-0">@foreach ($serials as $s)<li class="flex items-center justify-between gap-3 px-4 py-2"><span><span class="font-medium">{{ $s->plain() }}</span><span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([$s->from_time === '' ? null : Hours::clock($s->from_time), __('chamber_fee_rates.options.kind.'.$s->kind)])) }}</span></span>@allowed('health.chamber.fee.take')<a href="{{ route('panel.chamber_fees.take', ['serial' => $s->getKey()]) }}" class="btn-secondary shrink-0">{{ __('chamber_fees.buttons.take') }}</a>@endallowed</li>@endforeach</ul>
        <div class="mt-4">{{ $serials->links() }}</div>@endif
</x-layouts.panel>
