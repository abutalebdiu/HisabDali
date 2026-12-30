{{-- M84.05 Work that came back under warranty in a month (/panel/garage_warranties/back). Needs $report (Comebacks::report), $month, $months, $costs, $people. Added by hand (batch 47). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Facades\Route; $mayJob = Access::allows('service.garage.job.view') && Route::has('panel.garage_jobs.show'); @endphp
<x-layouts.panel :title="__('garage_warranties.back.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('garage_warranties.back.title') }}</h1>
    @include('garage_reminders::partials.nav', ['at' => 'back'])
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('garage_warranties.back.intro') }}</p>
    <form method="GET" action="{{ route('panel.garage_warranties.back') }}" class="mb-4 flex items-end gap-2"><div><label for="month" class="label">{{ __('garage_warranties.back.month') }}</label><select id="month" name="month" class="input">@foreach ($months as $one)<option value="{{ $one->format('Y-m') }}" @selected($one->eq($month))>{{ Display::digits($one->locale(app()->getLocale())->isoFormat('MMMM YYYY')) }}</option>@endforeach</select></div><button type="submit" class="btn-secondary">{{ __('garage_warranties.back.show') }}</button></form>
    @if ($report['rows'] === [])<p class="card max-w-3xl text-gray-600">{{ __('garage_warranties.back.none') }}</p>
    @else
        <p class="text-lg font-semibold">{{ __('garage_warranties.back.jobs', ['n' => Display::number($report['jobs'])]) }}@if ($costs) · {{ __('garage_warranties.back.cost', ['sum' => Money::show($report['cost'])]) }}@endif</p>
        @if ($costs)<p class="help mb-3 max-w-3xl">{{ __('garage_warranties.back.cost_help') }}</p>@endif
        <ul class="card mt-3 max-w-3xl divide-y divide-gray-100 !py-1">
            @foreach ($report['rows'] as $row)
                <li class="py-3 text-sm"><p class="font-medium">{{ Display::date($row['job']->taken_at->setTimezone('Asia/Dhaka')) }} · {{ $row['job']->vehicle->label() }}@if ($costs && $row['cost'] > 0) · {{ Money::show($row['cost']) }}@endif</p>
                    <p>{{ implode(', ', $row['works']) }}</p>
                    <p class="text-gray-600">@if ($mayJob)<a href="{{ route('panel.garage_jobs.show', $row['job']) }}" class="underline decoration-gray-300">{{ __('garage_warranties.job', ['n' => $row['job']->number()]) }}</a>@else{{ __('garage_warranties.job', ['n' => $row['job']->number()]) }}@endif @if ($row['earlier']) · {{ __('garage_warranties.back.first', ['n' => $row['earlier']->number()]) }}@endif @if ($people && $row['mechanics'] !== []) · {{ implode(', ', $row['mechanics']) }}@endif</p></li>
            @endforeach
        </ul>
        <div class="mt-4 grid max-w-3xl gap-4 sm:grid-cols-2">
            <section class="card text-sm"><h2 class="font-semibold">{{ __('garage_warranties.back.works') }}</h2><ul class="mt-1">@foreach ($report['works'] as $row)<li class="flex justify-between gap-3 py-1"><span>{{ $row['name'] }}</span><span class="shrink-0">{{ __('garage_warranties.back.times', ['n' => Display::number($row['n'])]) }}@if ($costs && $row['cost'] > 0) · {{ Money::show($row['cost']) }}@endif</span></li>@endforeach</ul></section>
            @if ($people && $report['mechanics'] !== [])<section class="card text-sm"><h2 class="font-semibold">{{ __('garage_warranties.back.mechanics') }}</h2><ul class="mt-1">@foreach ($report['mechanics'] as $row)<li class="flex justify-between gap-3 py-1"><span>{{ $row['name'] }}</span><span class="shrink-0">{{ __('garage_warranties.back.times', ['n' => Display::number($row['n'])]) }}</span></li>@endforeach</ul><p class="help">{{ __('garage_warranties.back.mechanics_help') }}</p></section>@endif
        </div>
    @endif
</x-layouts.panel>
