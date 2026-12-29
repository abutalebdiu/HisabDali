{{-- M78 Visits at farms of a day or of seven days: where, how far, the bill, what is owed. Needs $visits, $bills (VisitBills::figures), $day, $week. Added by hand (batch 45). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('vet_report.farm.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('vet_report.farm.title') }}</h1>
    <form method="GET" action="{{ route('panel.vet_report.farm') }}" class="mb-4 flex flex-wrap items-end gap-3 print:hidden"><x-form.date name="day" :label="__('vet_report.columns.day')" :value="$day" /><label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="week" value="1" class="h-5 w-5 accent-emerald-600" @checked($week)> {{ __('vet_report.farm.week') }}</label><button type="submit" class="btn-secondary">{{ __('vet_report.farm.show') }}</button></form>
    @if ($visits->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('vet_report.farm.none') }}</p>
    @else
        <ul class="grid gap-3 lg:grid-cols-2">@foreach ($visits as $v)
            @php $bill = $bills[(string) $v->id] ?? null; $place = implode(', ', array_filter([$v->party->village, $v->party->address ?? null])); @endphp
            <li class="card !p-4 text-sm"><a href="{{ route('panel.vet_visits.show', $v) }}" class="block"><span class="flex items-start justify-between gap-2"><span class="font-semibold">{{ $v->party->name }}</span><span class="shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ $v->state === 'here' ? __('vet_visits.here_farm') : __('vet_visits.states.'.$v->state) }}</span></span>
                @if ($place !== '')<span class="block text-gray-700">{{ $place }}</span>@endif
                <span class="block text-gray-600">@if ($week){{ Display::date($v->day) }} · @endif{{ $v->animalNames() }}@if ((float) $v->km > 0) · {{ __('vet_report.farm.km', ['n' => Display::quantity($v->km)]) }}@endif</span>
                <span class="mt-1 block">@if ($bill){{ __('vet_report.farm.bill', ['sum' => Money::show($bill['total'])]) }}@if ($bill['open'] > 0) · <span class="text-amber-800">{{ __('vet_report.farm.owed', ['sum' => Money::show($bill['open'])]) }}</span>@endif @elseif ($v->free){{ __('vet_visits.day.free') }}@else<span class="text-gray-600">{{ __('vet_visits.day.unbilled') }}</span>@endif</span></a></li>
        @endforeach</ul>
        <p class="mt-3 text-sm text-gray-700">{{ __('vet_report.farm.sum', ['n' => Display::number($visits->count()), 'km' => Display::quantity($visits->sum(fn ($v) => (float) $v->km)), 'owed' => Money::show(array_sum(array_column($bills, 'open')))]) }}</p>
    @endif
</x-layouts.panel>
