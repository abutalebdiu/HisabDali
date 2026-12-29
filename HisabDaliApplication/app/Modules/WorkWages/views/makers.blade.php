{{-- M70.03 Who made what one run of a production order says (/panel/factory_wages/makers/{run}). Needs $run (FactoryRun), $have (WorkEntry), $locked, $names, $steps. Added by hand (batch 42). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('work_wages.makers.title')">
    <a href="{{ route('panel.factory_orders.show', $run->order_id) }}" class="btn-link !px-0">← {{ Display::digits((string) $run->order->operation->code) }}</a>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('work_wages.makers.title') }}</h1>
    <p class="mb-3 text-gray-700">{{ $run->item->name }} · {{ Display::quantity($run->good) }} {{ $run->item->unitSymbol() }} · {{ Display::date($run->day) }}</p>
    @includeWhen(! $hrOn, 'work_wages::partials.hr_needed')
    @error('form')<p class="alert-error max-w-3xl" role="alert">{{ $message }}</p>@enderror
    @if (! $run->isDone())<p class="card max-w-3xl text-sm">{{ __('work_wages.errors.run_gone') }}</p>
    @elseif ($locked || ! $hrOn)
        @if ($locked)<p class="card mb-3 max-w-3xl text-sm">{{ __('work_wages.makers.locked') }}</p>@endif
        <ul class="card max-w-3xl divide-y divide-gray-100 text-sm">@forelse ($have as $e)<li class="flex justify-between gap-3 py-2"><span>{{ implode(', ', array_filter([$e->party?->name, $e->step])) }}</span><span class="tabular-nums">{{ $e->howMuch() }}</span></li>@empty<li>{{ __('work_wages.makers.none') }}</li>@endforelse</ul>
    @else
        <form method="POST" action="{{ route($base.'makers.save', $run) }}" class="card max-w-3xl space-y-3" novalidate>@csrf
            <p class="text-sm text-gray-600">{{ __('work_wages.makers.help') }} {{ __('work_wages.makers.by_good') }}</p>
            @include('work_wages::partials.people_fields', ['rows' => 3])
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
