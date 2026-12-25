{{-- M54.02 Seven days in one sheet: own meals of each member. Added by hand (batch 33). --}}
@php
    use App\Modules\MessMeals\Support\MealWords; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('mess_meals.grid.'.$k, $v);
    $may = fn (string $d): bool => ! isset($closed[substr($d, 0, 7)]);
@endphp
<x-layouts.panel :title="$w('week')">
    <h1 class="mb-3 text-xl font-semibold">{{ $w('week') }}</h1>
    @include('mess_meals::partials.nav', ['at' => 'week'])
    <nav class="mb-3 flex items-center gap-2"><a class="btn-secondary" href="{{ route('panel.mess_meals.week', ['until' => $before]) }}" aria-label="{{ $w('prev') }}">←</a><span class="text-center font-semibold">{{ __('mess_turns.from_until', ['from' => MealWords::day($from), 'until' => MealWords::day($until)]) }}</span>
        @if ($after !== null)<a class="btn-secondary" href="{{ route('panel.mess_meals.week', ['until' => $after]) }}" aria-label="{{ $w('next') }}">→</a>@endif</nav>
    @if ($rows === [])<p class="card max-w-xl text-gray-600">{{ $w('none') }}</p>
    @elseif (! $fits)<p class="card max-w-xl">{{ $w('week_long') }}</p>
    @else
        <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ $w('week_intro') }}</p>
        <form method="POST" action="{{ route('panel.mess_meals.week.save') }}" novalidate>@csrf
            <input type="hidden" name="until" value="{{ $until }}"><input type="hidden" name="was" value="{{ old('was', $was) }}">
            @foreach ($errors->all() as $message)<p class="error" role="alert">{{ $message }}</p>@endforeach
            <div class="card overflow-x-auto p-0"><table class="table text-sm">
                <thead><tr><th class="sticky left-0 bg-white">{{ $w('name') }}</th>@foreach ($days as $d => $info)<th class="text-center"><a class="btn-link !px-0" href="{{ route('panel.mess_meals.index', ['day' => $d]) }}">{{ MealWords::day($d) }}</a>
                    @if ($may($d))<label class="mt-1 flex items-center justify-center gap-1 whitespace-nowrap py-2 text-xs font-normal"><input type="checkbox" class="h-5 w-5 rounded border-gray-300 text-emerald-600" name="days[]" value="{{ $d }}" @checked(old('end') === null ? true : in_array($d, (array) old('days', []), true))> {{ $w('day_ok') }}</label>@endif
                    <span class="flex justify-center gap-1 text-xs font-normal text-gray-500">@foreach ($dayKinds[$d] as $kind)<span class="w-10">{{ __('mess.meals.'.$kind) }}</span>@endforeach</span></th>@endforeach</tr></thead>
                <tbody>@foreach ($rows as $id => $row)<tr><td class="sticky left-0 whitespace-nowrap bg-white">{{ $row['member']->name() }}</td>
                    @foreach ($row['cells'] as $d => $cell)<td class="text-center">@if ($cell !== null)<span class="flex justify-center gap-1">@foreach ($dayKinds[$d] as $kind)@if ($may($d))<input type="text" inputmode="decimal" autocomplete="off" name="meals[{{ $d }}][{{ $id }}][{{ $kind }}]" value="{{ old("meals.$d.$id.$kind", MealWords::show($cell['own'][$kind])) }}" aria-label="{{ $row['member']->name() }}, {{ MealWords::day($d) }}, {{ __('mess.meals.'.$kind) }}" @class(['input !h-10 !w-10 !px-0 text-center', 'input-error' => $errors->has("meals.$d.$id.$kind")])>@else<span class="w-10">{{ MealWords::show($cell['own'][$kind]) }}</span>@endif @endforeach</span>@if (array_sum($cell['guest']) > 0)<span class="text-xs text-gray-500">{{ __('mess_meals.sheet.guests_in', ['n' => MealWords::line($cell['guest'], $dayKinds[$d])]) }}</span>@endif @endif</td>@endforeach</tr>@endforeach</tbody>
                <tfoot><tr><th class="sticky left-0 bg-white">{{ $w('total') }}</th>@foreach ($days as $info)<th class="text-center">{{ MealWords::show($info['units']) }}</th>@endforeach</tr></tfoot>
            </table></div>
            <input type="hidden" name="end" value="1">
            <button type="submit" class="btn-primary mt-4 px-8 py-3 text-lg">{{ $w('save') }}</button>
        </form>
    @endif
</x-layouts.panel>
