{{-- M40.02 The fuel book (/panel/fuel_logs): what is worth a look, sums, and every fill. Needs $fills, $sums, $period, $filters, $show, $about, $unwritten, $vehicles, $drivers, $for, $query, $formats. Added by hand (batch 25). --}}
@php
    use App\Modules\FuelLogs\Models\FuelFill; use App\Modules\FuelLogs\Support\FuelSettings; use App\Modules\FuelLogs\Support\FuelSheets; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $options = fn (string $of, array $keys) => array_combine($keys, array_map(fn (string $k) => __('fuel_logs.'.$of.'.'.$k), $keys));
    $boxes = ['vehicle' => [__('fuel_logs.fields.asset_id'), $vehicles], 'driver' => [__('fuel_logs.fields.driver_id'), $drivers], 'kind' => [__('fuel_logs.fields.kind'), $options('kinds', array_keys(FuelSettings::KINDS))], 'paid' => [__('fuel_logs.fields.paid_by'), $options('paid_short', FuelFill::PAID)]];
@endphp
<x-layouts.panel :title="__('fuel_logs.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('fuel_logs.title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('fuel_logs.intro') }}</p></div>
        @if ($vehicles !== [])@allowed('transport.fleet.fuel.create')<a href="{{ route('panel.fuel_logs.create') }}" class="btn-primary !py-3 text-base">+ {{ __('fuel_logs.new') }}</a>@endallowed @endif
    </div>
    @include('fuel_logs::partials.nav', ['at' => 'index'])
    @if ($vehicles === [])
        @include('fuel_logs::partials.no_vehicle')
    @else
        @if ($show !== null)<p class="mb-3 text-sm"><a href="{{ route('panel.fuel_logs.index') }}" class="btn-link !px-0">← {{ __('fuel_logs.show_all') }}</a></p>
        @else
            @if ($about !== [])<a href="{{ route('panel.fuel_logs.index', ['show' => 'unusual']) }}" class="card mb-3 block border-amber-200 bg-amber-50 !py-3 text-sm text-amber-900 hover:underline">{{ trans_choice('fuel_logs.unusual_count', count($about), ['count' => Display::number(count($about))]) }} →</a>@endif
            @if ((int) $unwritten->n > 0)<a href="{{ route('panel.fuel_logs.index', ['show' => 'open']) }}" class="card mb-3 block border-amber-200 bg-amber-50 !py-3 text-sm text-amber-900 hover:underline">{{ trans_choice('fuel_logs.open_count', (int) $unwritten->n, ['count' => Display::number((int) $unwritten->n), 'amount' => Money::show((int) $unwritten->paisa)]) }} →</a>@endif
            <details class="card mb-3 !p-3 print:hidden" @if (array_filter(array_intersect_key($filters, $boxes)) !== []) open @endif><summary class="cursor-pointer text-sm font-medium">{{ __('fuel_logs.filter') }}</summary>
                <form method="GET" action="{{ route('panel.fuel_logs.index') }}" class="mt-3 grid gap-3 sm:grid-cols-3">
                    <input type="hidden" name="period" value="custom">@if ($filters['pump'])<input type="hidden" name="pump" value="{{ $filters['pump'] }}">@endif
                    <x-form.date name="from" :label="__('reports.from')" :value="$filters['from']" :max="now('Asia/Dhaka')->toDateString()" /><x-form.date name="to" :label="__('reports.to')" :value="$filters['to']" :max="now('Asia/Dhaka')->toDateString()" />
                    @foreach ($boxes as $key => [$label, $list])<div><label for="f_{{ $key }}" class="label">{{ $label }}</label><select id="f_{{ $key }}" name="{{ $key }}" class="input"><option value="">{{ __('fuel_logs.every') }}</option>@foreach ($list as $id => $name)<option value="{{ $id }}" @selected((string) $filters[$key] === (string) $id)>{{ $name }}</option>@endforeach</select></div>@endforeach
                    <div class="flex items-end"><button type="submit" class="btn-secondary w-full">{{ __('fuel_logs.show') }}</button></div>
                </form>
            </details>
            <p class="mb-2 text-sm text-gray-600">{{ $period->label() }}</p>
        @endif
        @include('fuel_logs::partials.sums')
        <section class="card" aria-label="{{ __('fuel_logs.nav.index') }}">
            @if ($show !== null)<h2 class="font-semibold">{{ __('fuel_logs.shown.'.$show) }}</h2><p class="help">{{ __('fuel_logs.shown_help.'.$show) }}</p>@endif
            @if ($fills->isEmpty())<p class="text-sm text-gray-600">{{ __($show === null ? 'fuel_logs.none' : 'fuel_logs.none_shown') }}</p>
            @else<ul class="divide-y divide-gray-100">@foreach ($fills as $fill)@include('fuel_logs::partials.row')@endforeach</ul><div class="mt-3">{{ $fills->links() }}</div>@endif
        </section>
        @include('fuel_logs::partials.formats', ['url' => fn (string $f) => route('panel.fuel_logs.index', ['export' => $f] + $query)])
    @endif
</x-layouts.panel>
