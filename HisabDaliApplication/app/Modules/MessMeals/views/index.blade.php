{{-- M54.02 The sheet of a day: everybody who eats, filled in, one button. Added by hand (batch 33). --}}
@php
    use App\Modules\MessMeals\Support\MealWords; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('mess_meals.sheet.'.$k, $v);
    $write = ! $closed && ! $old && \App\Support\Access\Access::allows('home.mess.meal.record');
    $title = __($day === $today ? 'mess_meals.title' : 'mess_meals.title_day');
@endphp
<x-layouts.panel :title="$title">
    <h1 class="mb-3 text-xl font-semibold">{{ $title }}</h1>
    @include('mess_meals::partials.nav', ['at' => 'index'])

    @if (! $any)
        <div class="card max-w-xl"><p>{{ $w('nobody_yet') }}</p>@if (\Illuminate\Support\Facades\Route::has('panel.mess_members.index'))@allowed('home.mess.member.view')<p class="mt-3"><a class="btn-primary" href="{{ route('panel.mess_members.index') }}">{{ $w('to_members') }}</a></p>@endallowed @endif</div>
    @else
        <nav class="mb-2 flex items-center gap-2" aria-label="{{ MealWords::day($day, true) }}">
            <a class="btn-secondary px-4 py-3" href="{{ route('panel.mess_meals.index', ['day' => $before]) }}" aria-label="{{ $w('before') }}">←</a>
            <span class="min-w-44 text-center font-semibold">{{ MealWords::day($day) }}</span>
            @if ($after !== null)<a class="btn-secondary px-4 py-3" href="{{ route('panel.mess_meals.index', ['day' => $after]) }}" aria-label="{{ $w('after') }}">→</a>@endif
        </nav>
        <ol class="mb-3 flex gap-1">@foreach ($dots as $dot)<li><a href="{{ route('panel.mess_meals.index', ['day' => $dot['day']]) }}" title="{{ $w('dot.'.$dot['state']) }}" @class(['flex h-11 w-11 flex-col items-center justify-center rounded-lg border text-sm', 'border-emerald-600 font-semibold' => $dot['day'] === $day, 'border-gray-200' => $dot['day'] !== $day])>{{ Display::number((int) substr($dot['day'], 8)) }}<span @class(['mt-0.5 h-1.5 w-1.5 rounded-full', 'bg-amber-500' => $dot['state'] === 'open', 'bg-emerald-600' => $dot['state'] === 'checked', 'bg-transparent' => $dot['state'] === 'none'])></span><span class="sr-only">{{ $w('dot.'.$dot['state']) }}</span></a></li>@endforeach</ol>
        @if ($open > 0)@allowed('home.mess.meal.record')<p class="mb-3"><a class="btn-link !px-0" href="{{ route('panel.mess_meals.open') }}">{{ __('mess_meals.open_days.link', ['n' => Display::number($open)]) }}</a></p>@endallowed @endif

        <p @class(['mb-3 max-w-2xl rounded-lg px-3 py-2 text-sm', 'bg-emerald-50 text-emerald-800' => $checked !== null, 'bg-amber-50 text-amber-900' => $checked === null])>
            @if ($checked !== null){{ $checked->checker === null ? $w('checked_nobody') : $w('checked', ['name' => $checked->checker->name, 'time' => Display::date($checked->checked_at->timezone('Asia/Dhaka'))]) }}@else{{ $w('not_checked') }}@endif
            @if ($closed)<span class="block">{{ $w('closed') }}</span>@elseif ($old)<span class="block">{{ $w('old') }}</span>@endif</p>

        @if ($rows === [] && $others === [])
            <p class="card max-w-xl text-gray-600">{{ $w('nobody') }}</p>
        @else
            <form method="POST" action="{{ route('panel.mess_meals.save') }}" class="card max-w-2xl" novalidate>@csrf
                <input type="hidden" name="day" value="{{ $day }}"><input type="hidden" name="was" value="{{ old('was', $was) }}">
                @foreach (['form', 'day', 'end', 'meals'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
                @if ($write)<p class="text-sm text-gray-600">{{ $w('intro') }}</p>@endif
                <ul class="divide-y divide-gray-100">@foreach ($rows as $id => $row)@include('mess_meals::partials.row')@endforeach</ul>
                @if ($others !== [])
                    <details class="border-t border-gray-100 pt-2" @if ($rows === []) open @endif><summary class="cursor-pointer py-1 text-sm text-gray-700">{{ $w('others', ['n' => Display::number(count($others))]) }}</summary><p class="help">{{ $w('others_help') }}</p>
                        <ul class="divide-y divide-gray-100">@foreach ($others as $id => $row)@include('mess_meals::partials.row')@endforeach</ul></details>
                @endif
                <div class="mt-3 border-t border-gray-200 pt-3">
                    <p class="flex flex-wrap gap-x-5 gap-y-1"><span class="font-semibold">{{ $w('totals') }}</span>
                        @foreach ($kinds as $kind)<span>{{ __('mess.meals.'.$kind) }} <strong data-sum="{{ $kind }}">{{ MealWords::show($sums['own'][$kind]) }}</strong> @if ($write || $sums['guest'][$kind] > 0)<span class="text-sm text-gray-600">+ {{ __('mess_meals.open_days.guest', ['n' => '']) }}<span data-sum="guest_{{ $kind }}">{{ MealWords::show($sums['guest'][$kind]) }}</span></span>@endif</span>@endforeach</p>
                    <p class="mt-1">{{ $w('total_meals') }}: <strong class="text-lg" data-sum="units">{{ MealWords::show($sums['units']) }}</strong></p>
                    <p class="help">{{ $w('counts_help', ['list' => implode(', ', array_map(fn ($k) => $w('count_one', ['kind' => __('mess.meals.'.$k), 'n' => MealWords::show($counts[$k])]), $kinds))]) }}</p>
                </div>
                <input type="hidden" name="end" value="1">
                @if ($write)<div class="sticky bottom-0 -mx-1 mt-3 bg-white px-1 py-3"><button type="submit" class="btn-primary w-full py-3 text-lg sm:w-auto sm:px-10">{{ $w($checked === null ? 'ok' : 'save_again') }}</button></div>@endif
            </form>
            @if ($write)@include('mess_meals::partials.step_js', ['counts' => $counts])@endif
        @endif
    @endif
</x-layouts.panel>
