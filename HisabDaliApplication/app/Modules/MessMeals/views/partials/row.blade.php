{{-- M54.02 One member on the sheet of a day. Needs $id, $row, $kinds, $write. Added by hand (batch 33). --}}
@php use App\Modules\MessMeals\Support\MealWords; $meal = $row['meal']; $guests = array_sum($meal['guest']) > 0 || $errors->has('meals.'.$id.'.guest.*') || array_filter((array) old('meals.'.$id.'.guest', []), fn ($v) => ! in_array($v, [null, '', '0', '০'], true)) !== []; @endphp
<li class="py-3">
    <p class="mb-1 flex flex-wrap items-baseline justify-between gap-x-3"><span class="font-medium">{{ $row['member']->name() }}</span>
        <span @class(['text-xs', 'font-semibold text-emerald-700' => $meal['from'] === 'self', 'text-gray-500' => $meal['from'] !== 'self'])>@if ($meal['from'] !== 'none'){{ __('mess_meals.sheet.by_'.$meal['from']) }}@endif @if ($meal['from'] !== 'usual' && $row['member']->eats && $meal['own'] !== $row['usual']) · {{ __('mess_meals.sheet.usual_is', ['line' => MealWords::line($row['usual'], $kinds)]) }}@endif</span></p>
    @if ($write)
        <div class="grid grid-cols-3 gap-2 sm:max-w-md">@foreach ($kinds as $kind)@include('mess_meals::partials.step', ['name' => "meals[$id][own][$kind]", 'units' => $meal['own'][$kind], 'label' => __('mess.meals.'.$kind), 'kind' => $kind])@endforeach</div>
        <details class="mt-1" @if ($guests) open @endif><summary class="cursor-pointer py-1 text-sm text-emerald-700">{{ __('mess_meals.sheet.guests') }}</summary>
            <div class="grid grid-cols-3 gap-2 sm:max-w-md">@foreach ($kinds as $kind)@include('mess_meals::partials.step', ['name' => "meals[$id][guest][$kind]", 'units' => $meal['guest'][$kind], 'label' => __('mess.meals.'.$kind), 'kind' => 'guest_'.$kind])@endforeach</div></details>
    @else
        <p>@foreach ($kinds as $kind)<span class="mr-4">{{ __('mess.meals.'.$kind) }} {{ MealWords::show($meal['own'][$kind]) }}</span>@endforeach @if (array_sum($meal['guest']) > 0)<span class="block text-sm text-gray-600">{{ __('mess_meals.sheet.guests') }}: {{ MealWords::line($meal['guest'], $kinds) }}</span>@endif</p>
    @endif
</li>
