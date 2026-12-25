{{-- M54.02 The own page of a member: today, tomorrow, stopping meals, the month, the account, the next turn. No other member's meals, sums or names, but the manager's and who shops (Support\OwnPage). Added by hand (batch 33). --}}
@php
    use App\Modules\MessMeals\Support\MealWords; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('my_mess.'.$k, $v);
    $write = $here && $ownMeals && \App\Support\Access\Access::allows('home.mess.own.record');
    $range = fn (string $a, string $b) => $a === $b ? MealWords::day($a) : $w('off.range', ['from' => MealWords::day($a), 'until' => MealWords::day($b)]);
    $steps = false;
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold">{{ $w('title') }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ $member->name() }}@if ($manager !== '') · {{ $w('manager', ['name' => $manager]) }}@endif</p>
    @if (! $here)<p class="card mb-4 max-w-2xl">{{ $w('left', ['day' => MealWords::day($member->left_on->toDateString(), true)]) }}</p>@endif
    @error('form')<p class="error mb-2" role="alert">{{ $message }}</p>@enderror

    @if ($days !== [])
        <div class="mb-4 grid max-w-3xl gap-4 sm:grid-cols-2">
            @foreach ($days as $day => $d)
                @php $may = $write && $d['why'] === null; $steps = $steps || $may; $mine = old('day') === $day; $guests = array_sum($d['meal']['guest']) > 0; @endphp
                <section class="card"><h2 class="font-semibold">{{ $w('day.'.($day === $today ? 'today' : 'tomorrow')) }} <span class="text-sm font-normal text-gray-600">{{ MealWords::day($day) }}</span></h2>
                    <p class="text-xs text-gray-500">{{ $w('day.'.['self' => 'mine', 'usual' => 'usual', 'sheet' => 'sheet', 'none' => 'none'][$d['meal']['from']]) }}</p>
                    @if ($may)
                        <form method="POST" action="{{ route('panel.my_mess.save') }}" class="mt-2 space-y-2" novalidate>@csrf<input type="hidden" name="day" value="{{ $day }}">
                            @foreach ($d['kinds'] as $kind)
                                @php $name = 'meals[own]['.$kind.']'; $box = 'own_'.$day.'_'.$kind; $value = $mine ? old('meals.own.'.$kind) : MealWords::show($d['meal']['own'][$kind]); @endphp
                                @include('mess_meals::my_mess.step')
                            @endforeach
                            <details @if ($guests || ($mine && $errors->has('meals.guest.*'))) open @endif><summary class="cursor-pointer py-2 text-sm text-emerald-700">{{ $w('day.guests') }}</summary><p class="help">{{ $w('day.guest_help') }}</p>
                                <div class="space-y-2">@foreach ($d['kinds'] as $kind)
                                    @php $name = 'meals[guest]['.$kind.']'; $box = 'guest_'.$day.'_'.$kind; $value = $mine ? old('meals.guest.'.$kind) : MealWords::show($d['meal']['guest'][$kind]); @endphp
                                    @include('mess_meals::my_mess.step')
                                @endforeach</div></details>
                            <button type="submit" class="btn-primary w-full py-3 text-base">{{ $w('day.save') }}</button>
                            <p class="help">{{ $d['until'] === null ? $w('day.until_any') : $w('day.until', ['time' => MealWords::hour((int) $d['until']->hour)]) }}</p>
                        </form>
                    @else
                        <p class="mt-2">@foreach ($d['kinds'] as $kind)<span class="mr-4">{{ __('mess.meals.'.$kind) }} <strong>{{ MealWords::show($d['meal']['own'][$kind]) }}</strong></span>@endforeach</p>
                        @if ($guests)<p class="text-sm text-gray-600">{{ $w('month.guest', ['n' => MealWords::line($d['meal']['guest'], $d['kinds'])]) }}</p>@endif
                        @if ($d['why'] !== null && $d['why'] !== 'not_here')<p class="help">{{ __('mess_meals.errors.'.$d['why']) }}</p>@if ($manager !== '')<p class="text-sm">{{ $w('day.ask', ['name' => $manager]) }}</p>@endif @endif
                    @endif
                </section>
            @endforeach
        </div>
    @endif

    @if ($write)
        <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('off.title') }}</h2>
            @foreach ($offs as $off)
                <form method="POST" action="{{ route('panel.my_mess.again') }}" class="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-amber-50 px-3 py-2">@csrf<input type="hidden" name="from" value="{{ $off['from'] }}"><input type="hidden" name="until" value="{{ $off['until'] }}">
                    <span class="text-sm">{{ $w('off.now', ['days' => $range($off['from'], $off['until'])]) }}</span><button type="submit" class="btn-secondary">{{ $w('off.again') }}</button></form>
            @endforeach
            <details class="mt-1" @if ($errors->has('from') || $errors->has('until')) open @endif><summary class="cursor-pointer py-2 text-emerald-700">{{ $w('off.save') }}</summary>
                <form method="POST" action="{{ route('panel.my_mess.off') }}" class="space-y-3" novalidate>@csrf<p class="help">{{ $w('off.help') }}</p>
                    <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="from" :label="$w('fields.from')" :value="$tomorrow" :min="$today" :max="$last" required /><x-form.date name="until" :label="$w('fields.until')" :min="$today" :max="$last" required /></div>
                    <button type="submit" class="btn-primary px-6 py-3">{{ $w('off.save') }}</button></form></details></section>
    @endif

    @if ($here)
        <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('turn.title') }}</h2>
            <p class="mt-1">{{ $turn === null ? $w('turn.mine_none') : $w('turn.mine', ['days' => $range($turn->from_on->toDateString(), $turn->until_on->toDateString())]) }}</p>
            @foreach ([$today => 'turn.today', $tomorrow => 'turn.tomorrow'] as $day => $words)@if (($shops[$day] ?? null) !== null)<p class="text-sm text-gray-600">{{ $w($words, ['name' => $shops[$day]->name()]) }}</p>@endif @endforeach</section>
    @endif

    <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('month.title') }}</h2>
        <nav class="mt-2 flex items-center gap-2" aria-label="{{ MealWords::month($month) }}"><a class="btn-secondary" href="{{ route('panel.my_mess.index', ['month' => $before]) }}" aria-label="{{ $w('month.before') }}">←</a><span class="min-w-32 text-center font-semibold">{{ MealWords::month($month) }}</span>
            @if ($after !== null)<a class="btn-secondary" href="{{ route('panel.my_mess.index', ['month' => $after]) }}" aria-label="{{ $w('month.after') }}">→</a>@endif</nav>
        <dl class="mt-3 grid grid-cols-2 gap-3"><div><dt class="text-sm text-gray-600">{{ $w('month.mine') }}</dt><dd class="text-2xl font-semibold">{{ MealWords::show($own['units']) }}</dd>@if ($own['guest'] > 0)<dd class="text-xs text-gray-500">{{ $w('month.guests', ['n' => MealWords::show($own['guest'])]) }}</dd>@endif</div>
            @if ($all !== null)<div><dt class="text-sm text-gray-600">{{ $w('month.all') }}</dt><dd class="text-2xl font-semibold">{{ MealWords::show($all) }}</dd></div>@endif</dl>
        <p class="help">{{ $w('month.note') }}</p>
        @if ($own['days'] === [])<p class="mt-2 text-gray-600">{{ $w('month.none') }}</p>
        @else<details class="mt-2"><summary class="cursor-pointer py-1 text-emerald-700">{{ $w('month.days') }}</summary>
            <ul class="divide-y divide-gray-100 text-sm">@foreach (array_reverse($own['days']) as $line)<li @class(['flex justify-between gap-3 py-2', 'text-gray-500' => ! $line['checked']])><span>{{ MealWords::day($line['day']) }}@if (! $line['checked']) <span class="text-xs">({{ $w($line['later'] ? 'month.later' : 'month.open') }})</span>@endif</span><span class="text-right">{{ MealWords::line($line['meal']['own'], $own['kinds']) }}@if (array_sum($line['meal']['guest']) > 0)<span class="block text-xs">{{ $w('month.guest', ['n' => MealWords::line($line['meal']['guest'], $own['kinds'])]) }}</span>@endif</span></li>@endforeach</ul></details>@endif
    </section>

    @includeIf('mess_money::partials.my_account', ['member' => $member])

    @if ($write)
        <section class="card mb-4 mt-4 max-w-2xl"><details @if ($errors->has('usual.*')) open @endif><summary class="cursor-pointer font-semibold">{{ $w('usual.title') }} <span class="text-sm font-normal text-gray-600">{{ MealWords::line($usual, $kinds) }}</span></summary>
            <form method="POST" action="{{ route('panel.my_mess.usual') }}" class="mt-2 space-y-2" novalidate>@csrf<p class="help">{{ $w('usual.help') }}</p>
                @foreach ($kinds as $kind)
                    @php $name = 'usual['.$kind.']'; $box = 'usual_'.$kind; $value = old('usual.'.$kind, MealWords::show((int) ($usual[$kind] ?? 0))); $steps = true; @endphp
                    @include('mess_meals::my_mess.step')
                @endforeach
                <button type="submit" class="btn-primary px-6 py-3">{{ $w('usual.save') }}</button></form></details></section>
        @if ($steps)@include('mess_meals::partials.step_js')@endif
    @endif
</x-layouts.panel>
