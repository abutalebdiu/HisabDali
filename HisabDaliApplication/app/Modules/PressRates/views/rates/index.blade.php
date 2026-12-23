{{-- M46.02 All rates of a press on one page (/panel/press_rates). Needs $lists, $set. Added by hand (batch 28). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display; use App\Modules\PressRates\Support\PressWords;
    $none = $lists->every->isEmpty();
    $top = ['profit' => $set['profit_bp'] === null ? null : Display::number($set['profit_bp'] / 100).'%', 'labour_job' => $set['labour_job_paisa'] === null ? null : Money::show($set['labour_job_paisa']), 'labour_hour' => $set['labour_hour_paisa'] === null ? null : Money::show($set['labour_hour_paisa']),
        'gap' => __('press_rates.inches', ['n' => Display::digits(PressWords::plain($set['gap']))]), 'round_paisa' => __('press_rates.settings.rounds.'.$set['round_paisa'])];
@endphp
<x-layouts.panel :title="__('press_rates.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('press_rates.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('press_rates.intro') }}</p>
    @include('press_rates::partials.nav', ['at' => 'rates'])
    <p class="mb-4"><a href="{{ route('panel.press_rates.samples') }}" @class(['btn-primary' => $none, 'btn-secondary' => ! $none])>{{ __('press_rates.samples.title') }}</a></p>

    <section class="card mb-6 max-w-3xl" aria-labelledby="top-title">
        <div class="flex items-center justify-between gap-3"><h2 id="top-title" class="font-semibold">{{ __('press_rates.settings.title') }}</h2><a href="{{ route('panel.press_rates.settings') }}" class="btn-link !px-0">{{ __('press_rates.write') }}</a></div>
        <dl class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($top as $key => $text)<div class="flex justify-between gap-3 py-1.5"><dt class="text-gray-600">{{ __('press_rates.settings.fields.'.$key) }}</dt><dd class="text-right font-medium">@if ($text === null)<span class="text-amber-800">{{ __('press_rates.not_written') }}</span>@else{{ $text }}@endif</dd></div>@endforeach</dl>
    </section>

    @foreach ($lists as $list => $rows)
        <section class="mb-6 max-w-3xl" aria-labelledby="{{ $list }}-title">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2"><h2 id="{{ $list }}-title" class="font-semibold"><a href="{{ route('panel.press_'.$list.'.index') }}" class="hover:underline">{{ __('press_'.$list.'.title') }}</a></h2><a href="{{ route('panel.press_'.$list.'.create') }}" class="btn-secondary">+ {{ __('press_rates.add.'.$list) }}</a></div>
            @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('press_rates.none.'.$list) }}</p>
            @else<ul class="card divide-y divide-gray-100 !p-0">@foreach ($rows as $row)@include('press_rates::partials.row')@endforeach</ul>@endif
        </section>
    @endforeach
</x-layouts.panel>
