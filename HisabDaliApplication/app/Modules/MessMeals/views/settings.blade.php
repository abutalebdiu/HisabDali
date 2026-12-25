{{-- M54.02 What a meal of each kind counts, and who may write own meals until when. Added by hand (batch 33). --}}
@php
    use App\Modules\MessMeals\Support\Counts; use App\Modules\MessMeals\Support\MealWords;
    $w = fn (string $k, array $v = []) => __('mess_meals.settings.'.$k, $v);
    $choices = array_combine(Counts::VALUES, array_map(fn (int $v) => $v === 0 ? $w('no_meal') : MealWords::show($v), Counts::VALUES));
    $list = implode(', ', array_map(fn ($k) => __('mess_meals.sheet.count_one', ['kind' => __('mess.meals.'.$k), 'n' => $choices[$now[$k]] ?? MealWords::show($now[$k])]), $kinds));
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-3 text-xl font-semibold">{{ $w('title') }}</h1>
    @include('mess_meals::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.mess_meals.settings.save') }}" class="card max-w-xl space-y-5" novalidate>@csrf @method('PUT')
        <fieldset><legend class="font-semibold">{{ $w('counts') }}</legend><p class="help">{{ $w('counts_help') }}</p>
            <div class="mt-2 grid grid-cols-3 gap-3">@foreach ($kinds as $kind)
                <div><label class="label" for="counts_{{ $kind }}">{{ __('mess.meals.'.$kind) }}</label><select class="input !h-12" id="counts_{{ $kind }}" name="counts[{{ $kind }}]">@foreach ($choices as $value => $text)<option value="{{ $value }}" @selected((string) old('counts.'.$kind, $counts[$kind]) === (string) $value)>{{ $text }}</option>@endforeach</select>@error('counts.'.$kind)<p class="error">{{ $message }}</p>@enderror</div>
            @endforeach</div>@error('counts')<p class="error">{{ $message }}</p>@enderror
            <p class="help mt-2">{{ $w('now', ['list' => $list]) }} {{ $w('from', ['month' => MealWords::month($next)]) }}</p></fieldset>
        <x-form.checkbox name="own_meals" :label="$w('own')" :checked="$set['own_meals']" :help="$w('own_help')" />
        <div><label class="label" for="own_until">{{ $w('own_until') }}</label><select class="input !h-12 max-w-sm" id="own_until" name="own_until"><option value="">{{ $w('own_until_any') }}</option>@foreach (range(6, 23) as $hour)<option value="{{ $hour }}" @selected((string) old('own_until', $set['own_until']) === (string) $hour)>{{ $w('own_until_hour', ['hour' => MealWords::hour($hour)]) }}</option>@endforeach</select>@error('own_until')<p class="error">{{ $message }}</p>@enderror</div>
        <button type="submit" class="btn-primary px-6 py-3">{{ $w('save') }}</button>
    </form>
</x-layouts.panel>
