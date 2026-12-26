{{-- M57.02 On the page of a flock: the last seven days of its book. Needs $batch. Added by hand (batch 35). --}}
@php
    use App\Modules\PoultryDaily\Support\DaySheet; use App\Modules\PoultryDaily\Support\FlockDays; use App\Support\Access\Access; use App\Support\Display;
    $all = FlockDays::of($batch); $rows = array_reverse(array_slice($all, -7, null, true)); $fed = array_filter(array_column($all, 'feed')); $w = fn (string $k, array $v = []) => __('poultry_daily.'.$k, $v);
@endphp
<section class="card" aria-labelledby="days-title">
    <div class="flex flex-wrap items-center justify-between gap-2"><h2 id="days-title" class="font-semibold">{{ $w('table.title') }}</h2><span class="text-sm text-gray-600">{{ $w('table.week') }}@if ($fed !== []) · {{ $w('table.feed_sum') }} {{ __('livestock.now.kg', ['n' => Display::quantity(round(array_sum($fed), 3))]) }}@endif</span></div>
    @include('poultry_daily::partials.rows', ['rows' => $rows, 'write' => $batch->isRunning() && Access::allows('agri.livestock.record.create') ? DaySheet::firstDay() : null])
    <p class="mt-2 flex flex-wrap gap-3 text-sm"><a href="{{ route('panel.poultry_daily.show', $batch) }}" class="underline">{{ $w('table.more') }}</a><a href="{{ route('panel.poultry_deaths.index', ['batch' => $batch->getKey(), 'period' => 'this_year']) }}" class="underline">{{ $w('deaths.title') }}</a>@if ($batch->isRunning())<a href="{{ route('panel.poultry_daily.blank', $batch) }}" target="_blank" rel="noopener" class="underline">{{ $w('blank.button') }}</a>@endif</p>
</section>
