{{-- M50.04 On the page of a big repair (/panel/building_works/...): what the flats were asked for it, and the button. ['work' => CommunityWork]. Added by hand (batch 31). --}}
@php
    use App\Modules\CommunityWorks\Support\Works; use App\Modules\FlatCosts\Support\FlatAsks; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $see = Access::allows('community.building.charge.view'); $mine = $work->type === Works::BUILDING; $asks = $mine ? FlatAsks::ofWork($work) : collect();
    $canAsk = $mine && Access::allows('community.building.charge.manage') && in_array($work->state(), [$work::PLANNED, $work::ACTIVE, $work::PAUSED], true);
@endphp
@if ($canAsk || $asks->isNotEmpty())
    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('flat_costs.work.title') }}</h2>
        @if ($asks->isNotEmpty())<ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($asks as $a)<li class="flex justify-between gap-3 py-2"><span><span class="block font-medium">@if ($see)<a href="{{ route('panel.flat_charges.levy', $a->id) }}" class="text-emerald-800 underline">{{ $a->title }}</a>@else{{ $a->title }}@endif</span><span class="block text-xs text-gray-600">{{ Display::date(Carbon::parse($a->day)) }} · {{ __('flat_costs.work.flats', ['n' => Display::number($a->flats)]) }}</span></span><span class="shrink-0 text-right"><span class="block font-semibold tabular-nums">{{ Money::show($a->asked) }}</span><span class="block text-xs text-gray-600 tabular-nums">{{ __('flat_costs.work.came', ['sum' => Money::show($a->came)]) }}</span></span></li>@endforeach</ul>
            <p class="help mt-1">{{ __('flat_costs.work.note') }}</p>
        @else<p class="mt-1 text-sm text-gray-600">{{ __('flat_costs.work.none') }}</p>@endif
        @if ($canAsk)<a href="{{ route('panel.flat_costs.ask', ['work' => $work->getKey()]) }}" class="btn-secondary mt-3 print:hidden">{{ __('flat_costs.work.button') }}</a>@endif
    </section>
@endif
