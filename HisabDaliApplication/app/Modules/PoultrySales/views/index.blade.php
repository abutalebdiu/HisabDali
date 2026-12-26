{{-- M57.04 Sales of a poultry farm, and who owes how much (/panel/poultry_sales). Needs $sales, $sums, $period, $hand, $debtors, $notes, $maySell. Added by hand (batch 35). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\PoultryEggs\Support\EggSettings; use App\Modules\PoultryEggs\Support\EggWords; use App\Modules\PoultrySales\Support\SaleWords; use App\Support\Access\Access; use App\Support\Display; $most = (int) EggSettings::get('debtors_shown'); @endphp
<x-layouts.panel :title="__('poultry_sales.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('poultry_sales.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('poultry_sales.intro') }}</p>
    @include('poultry_flocks::partials.nav', ['at' => 'sales'])
    @if ($maySell)
        <div class="mb-2 grid max-w-3xl grid-cols-2 gap-3">@foreach (['eggs', 'birds'] as $w)<a href="{{ route('panel.poultry_sales.create', ['what' => $w]) }}" class="btn-primary justify-center !py-4 text-lg">{{ __('poultry_sales.new.'.$w) }}</a>@endforeach</div>
        <p class="mb-4 flex flex-wrap gap-x-4 text-sm">@foreach (['litter', 'bags', 'other'] as $w)<a href="{{ route('panel.poultry_sales.create', ['what' => $w]) }}" class="btn-link !px-0">{{ __('poultry_sales.new.'.$w) }}</a>@endforeach</p>
    @endif
    @if ($hand > 0)<p class="mb-3 text-sm">{{ __('poultry_sales.hand', ['n' => EggWords::both($hand)]) }}: <a href="{{ route('panel.poultry_eggs.index') }}" class="underline">{{ __('poultry_eggs.title') }}</a></p>@endif

    @if ($debtors !== [])
        <section class="card mb-4 max-w-3xl text-sm" aria-label="{{ __('poultry_sales.debtors') }}"><h2 class="font-semibold">{{ __('poultry_sales.debtors') }}</h2><p class="text-xs text-gray-600">{{ __('poultry_sales.debtors_help') }}</p>
            <ul class="mt-1 divide-y divide-gray-100">@foreach (array_slice($debtors, 0, $most) as $d)<li class="flex items-center justify-between gap-3 py-2"><span class="min-w-0">{{ $d['name'] }}</span><span class="shrink-0"><strong>{{ Money::show($d['paisa']) }}</strong>@if (Route::has('panel.collections.create') && Access::allows('core.sales.collection.create')) <a href="{{ route('panel.collections.create', ['party' => $d['id']]) }}" class="btn-link !py-0">{{ __('poultry_sales.collect') }}</a>@endif</span></li>@endforeach</ul>
            <p class="mt-1">@if (count($debtors) > $most)<span class="text-gray-600">{{ __('poultry_sales.more_debtors', ['n' => Display::number(count($debtors) - $most)]) }}</span> @endif @allowed('core.ledger.dues.view')<a href="{{ route('panel.reports.dues') }}" class="btn-link !px-0">{{ __('poultry_sales.all_dues') }}</a>@endallowed</p></section>
    @endif

    @include('poultry_eggs::partials.period', ['url' => route('panel.poultry_sales.index'), 'keep' => []])
    @if ($sales->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('poultry_sales.none') }}</p>
    @else
        <p class="mb-3 text-sm">{{ __('poultry_sales.sum') }}: <strong>{{ Money::show((int) $sums->paisa) }}</strong> · {{ __('poultry_sales.n_sales', ['n' => Display::number((int) $sums->n)]) }}</p>
        <ul class="max-w-3xl space-y-2">
            @foreach ($sales as $s)
                @php $owed = $s->voucher?->duePaisa() ?? 0; @endphp
                <li class="card !p-0 text-sm"><a href="{{ route('panel.poultry_sales.show', $s) }}" class="flex items-start justify-between gap-3 p-3"><span class="min-w-0"><span class="font-medium">{{ SaleWords::what($s, $notes[$s->id] ?? null) }}</span><span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([Display::date($s->done_on), $s->party?->name ?? __('poultry_sales.no_name'), SaleWords::from($s)])) }}</span></span>
                    <span class="shrink-0 text-right"><span class="font-semibold">{{ Money::show($s->total_paisa) }}</span>@if ($owed > 0)<span class="block text-xs text-amber-800">{{ __('poultry_sales.due_here', ['due' => Money::show($owed)]) }}</span>@endif</span></a></li>
            @endforeach
        </ul>
        <div class="mt-4 max-w-3xl">{{ $sales->links() }}</div>
    @endif
</x-layouts.panel>
