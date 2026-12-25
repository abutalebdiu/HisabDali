{{-- M56.04 The personal calendar of a month: dots on the days, the list below. Needs $c (Calendar::month), $manage. Added by hand (batch 34). --}}
@php
    use App\Modules\MyDays\Support\Days; use App\Support\Display; use Carbon\CarbonImmutable;
    $dots = ['day' => 'bg-pink-500', 'bill' => 'bg-amber-500', 'paper' => 'bg-sky-600', 'task' => 'bg-emerald-600'];
    $title = __('my_days.months.'.$c['first']->month).' '.Display::digits((string) $c['first']->year); $full = array_filter($c['days']);
@endphp
<x-layouts.panel :title="__('my_days.calendar.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.my_days.index') }}" class="btn-link !px-0">← {{ __('my_days.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('my_days.calendar.title') }}</h1><p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('my_days.calendar.help') }}</p>
    <div class="mb-3 flex max-w-2xl items-center justify-between gap-2">
        @if ($c['before'])<a class="btn-secondary" href="{{ route('panel.my_days.calendar', ['month' => $c['before']]) }}" aria-label="{{ __('my_days.calendar.before') }}">←</a>@else<span></span>@endif
        <h2 class="text-lg font-semibold">{{ $title }}</h2>
        @if ($c['after'])<a class="btn-secondary" href="{{ route('panel.my_days.calendar', ['month' => $c['after']]) }}" aria-label="{{ __('my_days.calendar.after') }}">→</a>@else<span></span>@endif
    </div>
    <div class="card mb-4 grid max-w-2xl grid-cols-7 gap-1 !p-2 text-center">
        @foreach ([6, 0, 1, 2, 3, 4, 5] as $w)<span class="py-1 text-xs text-gray-600">{{ __('my_days.short.'.$w) }}</span>@endforeach
        @for ($i = 0; $i < $c['blanks']; $i++)<span></span>@endfor
        @foreach ($c['days'] as $day => $rows)
            @php $n = Display::number((int) substr($day, 8)); $box = 'flex h-12 flex-col items-center justify-center rounded-lg '.($day === $c['today'] ? 'border-2 border-emerald-600 font-semibold' : 'border border-transparent'); @endphp
            @if ($rows === [])<span class="{{ $box }}">{{ $n }}</span>@else<a href="#d{{ $day }}" class="{{ $box }} bg-gray-50 font-medium">{{ $n }}<span class="mt-0.5 flex gap-0.5" aria-hidden="true">@foreach (array_slice(array_values(array_unique(array_column($rows, 'kind'))), 0, 4) as $kind)<span class="h-1.5 w-1.5 rounded-full {{ $dots[$kind] ?? 'bg-gray-500' }}"></span>@endforeach</span><span class="sr-only">{{ __('my_days.calendar.items', ['n' => Display::number(count($rows))]) }}</span></a>@endif
        @endforeach
    </div>
    <p class="mb-3 flex max-w-2xl flex-wrap gap-4 text-sm">@foreach ($dots as $kind => $color)<span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full {{ $color }}"></span>{{ __('my_days.calendar.kinds.'.$kind) }}</span>@endforeach</p>
    @if ($full === [])<p class="card max-w-2xl text-gray-600">{{ __('my_days.calendar.none') }}</p>@else
        <div class="max-w-2xl space-y-3">@foreach ($full as $day => $rows)@php $on = CarbonImmutable::parse($day); @endphp
            <section id="d{{ $day }}" class="card !py-3"><h3 class="font-semibold">{{ Days::words($on) }}, {{ __('my_days.weekdays.'.$on->dayOfWeek) }}@if ($day === $c['today']) <span class="text-sm font-normal text-emerald-700">({{ __('my_days.when.0') }})</span>@endif</h3>
                <ul class="mt-1 divide-y divide-gray-100">@foreach ($rows as $row)<li><a href="{{ $row['url'] }}" class="flex min-h-12 items-center gap-2 py-2 hover:underline"><span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $dots[$row['kind']] ?? 'bg-gray-500' }}"></span><span>@if ($row['time']){{ Display::digits(substr($row['time'], 0, 5)) }} @endif{{ $row['title'] }}@if ($row['late']) <span class="text-sm text-red-700">({{ __('my_days.calendar.late') }})</span>@endif</span></a></li>@endforeach</ul></section>
        @endforeach</div>
    @endif
    @if ($manage)<p class="mt-4"><a href="{{ route('panel.my_days.create') }}" class="btn-primary">+ {{ __('my_days.form.new') }}</a></p>@endif
</x-layouts.panel>
