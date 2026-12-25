{{-- M54.02 The meals of a month: members by day. Added by hand (batch 33). --}}
@php
    use App\Modules\MessMeals\Support\MealWords; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('mess_meals.grid.'.$k, $v); $label = MealWords::month($month);
    $notYet = array_filter(array_keys($days), fn ($d) => ! $days[$d]['checked'] && ! $days[$d]['later'] && $days[$d]['units'] > 0);
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-3 text-xl font-semibold">{{ $w('title') }}</h1>
    @include('mess_meals::partials.nav', ['at' => 'month'])
    <nav class="mb-4 flex items-center gap-2" aria-label="{{ $label }}"><a class="btn-secondary" href="{{ route('panel.mess_meals.month', ['month' => $before]) }}" aria-label="{{ $w('prev') }}">←</a><span class="min-w-32 text-center font-semibold">{{ $label }}</span>
        @if ($after !== null)<a class="btn-secondary" href="{{ route('panel.mess_meals.month', ['month' => $after]) }}" aria-label="{{ $w('next') }}">→</a>@endif</nav>
    @if ($rows === [])<p class="card max-w-xl text-gray-600">{{ $w('none') }}</p>
    @else
        <p class="mb-2 flex gap-4"><a class="btn-link !px-0" href="{{ route('panel.mess_meals.print', ['month' => $month]) }}">{{ $w('print') }}</a><a class="btn-link !px-0" href="{{ route('panel.mess_meals.export', ['month' => $month]) }}">{{ $w('excel') }}</a></p>
        <div class="card overflow-x-auto p-0"><table class="table text-sm">
            <thead><tr><th class="sticky left-0 bg-white">{{ $w('name') }}</th>@foreach ($days as $d => $info)<th class="!px-1 text-center">@if ($info['later']){{ Display::number((int) substr($d, 8)) }}@else<a class="btn-link !px-1" href="{{ route('panel.mess_meals.index', ['day' => $d]) }}">{{ Display::number((int) substr($d, 8)) }}</a>@endif</th>@endforeach<th>{{ $w('own') }}</th><th>{{ $w('guest') }}</th><th>{{ $w('units') }}</th></tr></thead>
            <tbody>@foreach ($rows as $row)<tr><td class="sticky left-0 whitespace-nowrap bg-white">{{ $row['member']->name() }}</td>@foreach ($row['cells'] as $d => $cell)<td @class(['!px-1 text-center', 'text-gray-400' => ! $days[$d]['checked']])>@if ($cell !== null && (! $days[$d]['later'] || $cell['from'] === 'self')){{ MealWords::show($cell['units']) }}@endif</td>@endforeach<td>{{ MealWords::show($row['own']) }}</td><td>{{ MealWords::show($row['guest']) }}</td><td class="font-semibold">{{ MealWords::show($row['units']) }}</td></tr>@endforeach</tbody>
            <tfoot><tr><th class="sticky left-0 bg-white">{{ $w('total') }}</th>@foreach ($days as $d => $info)<th @class(['!px-1 text-center', 'text-gray-400' => ! $info['checked']])>@if (! $info['later']){{ MealWords::show($info['units']) }}@endif</th>@endforeach<th></th><th></th><th>{{ MealWords::show($units) }}</th></tr></tfoot>
        </table></div>
        <p class="help mt-2">{{ $w('help') }}</p>
        @if ($notYet !== [])<p class="mt-1 text-sm text-amber-800">{{ $w('open_note', ['days' => implode(', ', array_map(fn ($d) => Display::number((int) substr($d, 8)), $notYet))]) }} @allowed('home.mess.meal.record')<a class="btn-link" href="{{ route('panel.mess_meals.open') }}">{{ __('mess_meals.open_days.look') }}</a>@endallowed</p>@endif
    @endif
</x-layouts.panel>
