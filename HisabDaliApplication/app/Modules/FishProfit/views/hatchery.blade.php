{{-- M85.06 What each round of the hatchery cost and brought in (/panel/fish_profit/hatchery). Needs $rounds (HatchProfit::of), $formats. Added by hand (batch 48). --}}
@php
    use App\Modules\FishProfit\Support\ProfitPapers; use App\Modules\Hatchery\Support\HatchWords; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access;
    $w = fn (string $k, array $v = []) => __('fish_profit.'.$k, $v); $see = Access::allows('agri.fishery.hatchery.view');
@endphp
<x-layouts.panel :title="$w('hatchery')">
    <a href="{{ route('panel.fish_profit.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $w('hatchery') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('hatchery_intro') }}</p>
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    @if ($rounds === [])<p class="card max-w-xl text-gray-600">{{ $w('hatchery_none') }}</p>
    @else
        @foreach ($rounds as $r)
            <section class="card mb-3 max-w-3xl text-sm"><h2 class="font-semibold">@if ($see)<a href="{{ route('panel.hatchery.rounds.show', $r['run']) }}" class="underline">{{ ProfitPapers::round($r) }}</a>@else{{ ProfitPapers::round($r) }}@endif</h2>
                <dl class="mt-2 grid grid-cols-2 gap-x-6 gap-y-1 sm:grid-cols-3">@foreach (['cost', 'income', 'left'] as $k)<div><dt class="text-gray-600">{{ $w('rounds.'.$k) }}</dt><dd class="font-semibold">{{ Money::signed($r[$k]) }}</dd></div>@endforeach
                    @foreach (['spawn_left' => 'gram', 'fry_left' => 'piece'] as $k => $unit)@if ($r[$k] > 0)<div><dt class="text-gray-600">{{ $w('rounds.'.$k) }}</dt><dd>{{ HatchWords::qty($r[$k], $unit) }}</dd></div>@endif @endforeach
                    @if ($r['worth'] > 0)<div><dt class="text-gray-600">{{ $w('rounds.worth') }}</dt><dd>{{ Money::show($r['worth']) }}</dd></div>@endif</dl></section>
        @endforeach
        @if (collect($rounds)->contains(fn (array $r) => $r['worth'] > 0))<p class="max-w-3xl text-xs text-gray-600">{{ $w('worth_note') }}</p>@endif
        <p class="max-w-3xl text-xs text-gray-600">{{ $w('brood_note') }}</p>
    @endif
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.fish_profit.hatchery', ['export' => $f])])
</x-layouts.panel>
