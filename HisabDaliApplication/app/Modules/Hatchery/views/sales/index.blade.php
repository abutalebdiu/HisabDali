{{-- M85.05 Spawn and fry sold. Needs $sales, $sums, $period, $debtors. Added by hand (batch 47). --}}
@php use App\Modules\Hatchery\Support\HatchWords; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('hatchery.sales')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('hatchery.sales') }}</h1>
    @include('hatchery::partials.nav', ['at' => 'sales'])
    <p class="mb-4"><a href="{{ route('panel.hatchery.sales.create') }}" class="btn-primary">{{ __('hatchery.new_sale') }}</a></p>
    @if ($debtors !== [])<section class="card mb-4 max-w-3xl text-sm" aria-label="{{ __('hatchery.debtors') }}"><h2 class="font-semibold">{{ __('hatchery.debtors') }}</h2><ul class="divide-y divide-gray-100">@foreach (array_slice($debtors, 0, 10) as $d)<li class="flex justify-between gap-3 py-2"><span>@if (Route::has('panel.parties.show') && Access::allows('core.party.party.view'))<a class="btn-link !px-0" href="{{ route('panel.parties.show', $d['id']) }}">{{ $d['name'] }}</a>@else{{ $d['name'] }}@endif</span><span class="font-semibold">{{ Money::show($d['paisa']) }}</span></li>@endforeach</ul></section>@endif
    @include('mill_runs::partials.period', ['url' => route('panel.hatchery.sales.index'), 'keep' => []])
    @if ($sales->isEmpty())<p class="card max-w-xl text-gray-600">{{ __('hatchery.none_sales') }}</p>
    @else
        <p class="mb-2 font-medium">{{ __('hatchery.sums', ['n' => Display::number($sums->n), 'sum' => Money::show((int) $sums->paisa)]) }}</p>
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($sales as $sale)
            <li><a href="{{ route('panel.hatchery.sales.show', $sale) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="font-medium">{{ Display::date($sale->day) }} · {{ $sale->party?->name ?? __('hatchery.walk_in') }}</span><span class="block text-sm text-gray-600">{{ HatchWords::sale($sale) }}</span></span>
                <span class="shrink-0 text-right"><span class="font-semibold">{{ Money::show($sale->total_paisa) }}</span>@if (($sale->voucher?->duePaisa() ?? 0) > 0)<span class="block text-sm text-red-700">{{ __('hatchery.show.due') }} {{ Money::show($sale->voucher->duePaisa()) }}</span>@endif</span></a></li>
        @endforeach</ul><div class="mt-4">{{ $sales->links() }}</div>
        @include('hatchery::partials.papers', ['what' => 'sales', 'keep' => $period->query()])
    @endif
</x-layouts.panel>
