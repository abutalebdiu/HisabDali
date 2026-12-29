{{-- M73.05 On the page of a fund of a school or madrasa: given, spent on food, pay and the rest, what is left; never who eats there. Needs $fund, $period. Added by hand (batch 43). --}}
@php
    use App\Modules\Funds\Support\Funds; use App\Modules\Ledger\Support\Money; use App\Modules\SchoolCosts\Support\SchoolAccounts; use App\Support\Access\CurrentBusiness; use App\Support\Display;
    $f = SchoolAccounts::fund(CurrentBusiness::get(), (string) $fund->getKey(), $period->from->toDateString(), $period->to->toDateString()); $at = (string) $fund->getKey();
@endphp
<section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ Display::date($period->from) }} – {{ Display::date($period->to) }}</h2>
    <dl class="mt-2 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        @foreach (['given', 'food', 'pay', 'other', 'came_other', 'moved'] as $k)
            @continue(in_array($k, ['came_other', 'moved'], true) && $f[$k] === 0)
            <div><dt class="text-gray-600">{{ Funds::say('boarding.'.$k) }}</dt><dd class="text-base font-semibold tabular-nums">{{ Money::signed($f[$k]) }}</dd></div>
        @endforeach
        <div><dt class="text-gray-600">{{ __('funds.left') }}</dt><dd class="text-base font-semibold tabular-nums">{{ Money::signed($f['left']) }}</dd></div>
    </dl>
    @if ($fund->active)<p class="mt-3 flex flex-wrap gap-2 print:hidden">
        @allowed('education.school.gift.record')@allowed('education.school.gift.view')<a href="{{ route('panel.school_gifts.create', ['fund' => $at]) }}" class="btn-secondary">{{ __('school_gifts.actions.gift') }}</a>@endallowed @endallowed
        @allowed('education.school.cost.record')<a href="{{ route('panel.school_costs.create', ['kind' => 'food', 'fund' => $at]) }}" class="btn-secondary">{{ __('school_costs.food_cost') }}</a>@endallowed</p>@endif
    <p class="help mt-2">{{ Funds::say('no_children') }}</p>
</section>
