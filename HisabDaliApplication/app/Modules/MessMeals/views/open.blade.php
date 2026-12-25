{{-- M54.02 Days nobody has checked: shown with what would be taken, one press for the ticked ones. Added by hand (batch 33). --}}
@php use App\Modules\MessMeals\Support\MealWords; $w = fn (string $k, array $v = []) => __('mess_meals.open_days.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-3 text-xl font-semibold">{{ $w('title') }}</h1>
    @include('mess_meals::partials.nav', ['at' => 'open'])
    @if ($days === [])<p class="card max-w-xl">{{ $w('none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.mess_meals.open.save') }}" class="card max-w-2xl">@csrf
            <p class="text-sm text-gray-600">{{ $w('intro') }}</p>
            @foreach ($errors->all() as $message)<p class="error" role="alert">{{ $message }}</p>@endforeach
            <ul class="divide-y divide-gray-100">@foreach ($days as $d)
                <li class="py-2"><div class="flex items-center justify-between gap-3"><label class="flex min-h-11 flex-1 items-center gap-3"><input type="checkbox" class="h-6 w-6 rounded border-gray-300 text-emerald-600" name="days[]" value="{{ $d['day'] }}" checked><span class="font-medium">{{ MealWords::day($d['day']) }}</span></label><span>{{ $w('meals', ['n' => MealWords::show($d['units'])]) }}</span></div>
                    <details class="text-sm"><summary class="cursor-pointer py-1 text-emerald-700">{{ $w('who') }}</summary>
                        <ul class="mt-1">@foreach ($d['people'] as $one)<li class="flex justify-between gap-3 py-1"><span>{{ $one['name'] }}</span><span>{{ $one['line'] }}@if ($one['guest'] > 0) + {{ $w('guest', ['n' => MealWords::show($one['guest'])]) }}@endif</span></li>@endforeach</ul>
                        <a class="btn-link !px-0" href="{{ route('panel.mess_meals.index', ['day' => $d['day']]) }}">{{ $w('look') }}</a></details></li>
            @endforeach</ul>
            <button type="submit" class="btn-primary mt-3 w-full py-3 text-lg sm:w-auto sm:px-8">{{ $w('take') }}</button>
        </form>
    @endif
</x-layouts.panel>
