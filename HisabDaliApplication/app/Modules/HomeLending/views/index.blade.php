{{-- M52.04 Who owes me, whom I owe, by person, late ones first. Needs what HomeLendingController::index() gives. Added by hand (batch 32). --}}
@php use App\Modules\HomeLending\Support\Lending; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable; $w = fn (string $k, array $v = []) => __('home_lending.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1><p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @if ($may)<div class="mb-4 grid max-w-md grid-cols-2 gap-3">@foreach ([Lending::LENT, Lending::BORROWED] as $side)<a href="{{ route('panel.home_lending.create', ['side' => $side]) }}" @class(['justify-center text-center', 'btn-primary' => $side === Lending::LENT, 'btn-secondary' => $side !== Lending::LENT])>+ {{ $w('new.'.$side) }}</a>@endforeach</div>@endif
    <div class="grid gap-4 lg:grid-cols-2">@foreach ([Lending::LENT, Lending::BORROWED] as $side)
        <section><div class="mb-2 flex items-baseline justify-between gap-3"><h2 class="text-lg font-semibold">{{ $w('sides.'.$side) }}</h2><span class="text-lg font-semibold tabular-nums">{{ Money::show($totals[$side]) }}</span></div>
            @forelse ($people[$side] as $rows)
                <div class="card mb-3"><p class="flex justify-between gap-3 font-semibold"><span>{{ $rows[0]['party']?->name }}</span>@if (count($rows) > 1)<span class="tabular-nums">{{ Money::show($rows->sum('left')) }}</span>@endif</p>
                    <ul class="divide-y divide-gray-100 text-sm">@foreach ($rows as $r)<li><a href="{{ route('panel.home_lending.show', $r['loan']) }}" class="flex min-h-11 items-center justify-between gap-3 py-1.5 hover:bg-gray-50"><span><span class="block text-gray-600">{{ $w('given_on.'.$side, ['date' => Display::date($r['loan']->started_on)]) }}</span><span @class(['block', 'font-medium text-amber-900' => $r['late'], 'text-gray-600' => ! $r['late']])>{{ $r['due'] === null ? $w('no_due') : $w($r['late'] ? 'late' : 'due', ['date' => Display::date(CarbonImmutable::parse($r['due']))]) }}</span></span><span class="font-semibold tabular-nums">{{ Money::show($r['left']) }}</span></a></li>@endforeach</ul></div>
            @empty<p class="card text-sm text-gray-600">{{ $w('none.'.$side) }}</p>@endforelse</section>
    @endforeach</div>
    @if ($over->isNotEmpty())<details class="card mt-4"><summary class="cursor-pointer font-medium">{{ $w('over_list', ['n' => Display::number($over->count())]) }}</summary>
        <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($over as $loan)<li class="py-2"><a href="{{ route('panel.home_lending.show', $loan) }}" class="btn-link !px-0">{{ $loan->party?->name }}</a> <span class="text-gray-600">{{ $w('given_on.'.Lending::side($loan), ['date' => Display::date($loan->started_on)]) }} · {{ $w(Lending::wasMistake($loan) ? 'mistake' : 'settled') }}</span></li>@endforeach</ul></details>@endif
    @if ($full)<p class="mt-4 text-sm text-gray-600"><a href="{{ route('panel.loans.index') }}" class="btn-link !px-0">{{ $w('full_page') }}</a><br>{{ $w('full_help') }}</p>@endif
</x-layouts.panel>
