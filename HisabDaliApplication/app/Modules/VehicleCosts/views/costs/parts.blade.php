{{-- M37.05 Parts used in repairs (/panel/vehicle_costs/parts). Needs $parts, $period, $vehicle, $vehicles, $words, $part, $times, $query, $formats. Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; $here = fn (array $q = []) => route('panel.vehicle_costs.parts', $q + $query); @endphp
<x-layouts.panel :title="__('vehicle_costs.parts_title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('vehicle_costs.parts_title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('vehicle_costs.parts_intro') }}</p>
    @include('vehicle_costs::partials.nav', ['at' => 'parts'])
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    <form method="GET" action="{{ route('panel.vehicle_costs.parts') }}" class="card mb-3 grid gap-3 !p-3 sm:grid-cols-5">
        <input type="hidden" name="period" value="custom">
        <x-form.date name="from" :label="__('reports.from')" :value="$period->from->toDateString()" :max="now('Asia/Dhaka')->toDateString()" />
        <x-form.date name="to" :label="__('reports.to')" :value="$period->to->toDateString()" :max="now('Asia/Dhaka')->toDateString()" />
        <div><label for="parts_vehicle" class="label">{{ __('vehicle_costs.columns.vehicle') }}</label><select id="parts_vehicle" name="vehicle" class="input"><option value="">{{ __('vehicle_costs.every_vehicle') }}</option>@foreach ($vehicles as $id => $name)<option value="{{ $id }}" @selected((string) $vehicle?->getKey() === $id)>{{ $name }}</option>@endforeach</select></div>
        <div><label for="parts_q" class="label">{{ __('vehicle_costs.search') }}</label><input type="search" id="parts_q" name="q" value="{{ $words }}" maxlength="60" class="input"></div>
        <div class="flex items-end"><button type="submit" class="btn-secondary w-full">{{ __('vehicle_costs.show') }}</button></div>
    </form>
    <p class="mb-3 text-sm text-gray-600">{{ $period->label() }}</p>

    @if ($part && $times)
        <section class="card mb-4" aria-labelledby="part-title">
            <div class="flex items-start justify-between gap-3"><h2 id="part-title" class="font-semibold">{{ __('vehicle_costs.part_times', ['part' => $part->name]) }}</h2><a href="{{ $here() }}" class="btn-link !px-0 text-sm">{{ __('vehicle_costs.close') }}</a></div>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($times as $t)
                    <li class="flex items-start justify-between gap-3 py-2.5">
                        <div class="min-w-0"><a href="{{ route('panel.vehicle_costs.jobs.show', $t->job_id) }}" class="font-medium hover:underline">{{ Display::date(Carbon::parse($t->done_on)) }} · {{ $vehicles[$t->asset_id] ?? '' }}</a>
                            <span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([$t->title, $t->value !== null ? __('vehicle_costs.job.km', ['value' => Display::quantity($t->value)]) : null, $t->qty !== null ? '× '.Display::quantity($t->qty) : null, $t->kind === 'stock' ? __('vehicle_costs.from_stock') : null])) }}</span></div>
                        <span class="shrink-0 font-medium">{{ Money::show((int) $t->amount_paisa) }}</span>
                    </li>
                @endforeach
            </ul>
            <div class="mt-2">{{ $times->links() }}</div>
        </section>
    @endif

    @if ($parts->isEmpty())<p class="card text-gray-600">{{ __('vehicle_costs.parts_none') }}</p>
    @else
        <ul class="card mb-4 divide-y divide-gray-100 !py-1 text-sm">
            @foreach ($parts as $p)
                <li class="flex items-start justify-between gap-3 py-2.5">
                    <div class="min-w-0"><a href="{{ $here(['part' => $p->name_key]) }}" class="font-medium hover:underline">{{ $p->name }}</a>
                        <span class="block text-xs text-gray-600">{{ __('vehicle_costs.times', ['n' => Display::number($p->times)]) }} · {{ __('vehicle_costs.in_vehicles', ['n' => Display::number($p->vehicles)]) }} · {{ __('vehicle_costs.columns.last') }} {{ Display::date(Carbon::parse($p->last_on)) }}</span></div>
                    <span class="shrink-0 font-medium">{{ Money::show($p->paisa) }}</span>
                </li>
            @endforeach
            <li class="flex justify-between gap-3 py-2.5 font-semibold"><span>{{ __('vehicle_costs.job.total') }}</span><span>{{ Money::show((int) $parts->sum('paisa')) }}</span></li>
        </ul>
        @include('vehicle_costs::partials.formats', ['url' => fn (string $f) => $here(['export' => $f])])
    @endif
</x-layouts.panel>
