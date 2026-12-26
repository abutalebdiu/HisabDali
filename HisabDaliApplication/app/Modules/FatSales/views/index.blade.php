{{-- M59.04 Sales of fattened animals: by day, place and buyer, with sums and dues; those that are sold and still here stand first. Needs $sales, $used, $sums, $period, $place, $party, $buyers, $stay, $byPlace, $maySell, $formats. Added by hand (batch 36). --}}
@php use App\Modules\FatSales\Support\FatSaleWords; use App\Modules\Ledger\Support\Money; use App\Support\Display; $with = array_filter(['place' => $place, 'party' => $party]); @endphp
<x-layouts.panel :title="__('fat_sales.title')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('fat_sales.title') }}</h1>
        @if ($maySell)<a href="{{ route('panel.fat_sales.create') }}" class="btn-primary">+ {{ __('fat_sales.new') }}</a>@endif</div>
    @includeIf('fat_cattle::partials.nav', ['at' => 'sales'])
    @if ($stay->isNotEmpty())
        <section class="card mb-4"><h2 class="font-semibold">{{ __('fat_sales.stay.title') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($stay as $s)<li class="flex justify-between gap-3 py-2"><a class="underline decoration-gray-300" href="{{ route('panel.fat_sales.show', $s->sale_key) }}">{{ $s->trade->unitRow->asset->name }}</a><span class="text-right">{{ $s->trade->party?->name }}<span class="block text-gray-600">{{ __('fat_sales.stay.until', ['day' => Display::date($s->keep_until)]) }}</span></span></li>@endforeach</ul></section>
    @endif
    <form method="GET" action="{{ route('panel.fat_sales.index') }}" class="card mb-4 grid grid-cols-2 items-end gap-3 sm:grid-cols-5">
        <input type="hidden" name="period" value="custom">
        <x-form.date name="from" :label="__('fat_sales.from')" :value="$period->from->toDateString()" /><x-form.date name="to" :label="__('fat_sales.to')" :value="$period->to->toDateString()" />
        <x-form.select name="place" :label="__('fat_sales.fields.place')" :options="__('fat_sales.places')" :value="$place" />
        <x-form.select name="party" :label="__('fat_sales.buyer')" :options="collect($buyers)->pluck('name', 'id')" :value="$party" />
        <button type="submit" class="btn-secondary justify-center">{{ __('ui.view') }}</button>
    </form>
    @if ($sales->isEmpty())
        <p class="card max-w-2xl text-gray-600">{{ __('fat_sales.none') }}</p>
    @else
        <dl class="mb-3 grid grid-cols-2 gap-2 sm:grid-cols-5"><div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('fat_sales.sold_n') }}</dt><dd class="font-semibold">{{ Display::number($sales->count()) }}</dd></div>
            @foreach (['price', 'advance', 'paid', 'due'] as $k)<div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('fat_sales.columns.'.$k) }}</dt><dd class="font-semibold">{{ Money::show($sums[$k]) }}</dd></div>@endforeach</dl>
        <p class="mb-2 text-sm text-gray-600">@foreach ($byPlace as $where => $p){{ __('fat_sales.places.'.$where) }}: {{ __('fat_sales.n_animals', ['n' => Display::number($p['n'])]) }}, {{ Money::show($p['paisa']) }}@if (! $loop->last) · @endif @endforeach</p>
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.fat_sales.index', $with + ['period' => 'custom', 'from' => $period->from->toDateString(), 'to' => $period->to->toDateString(), 'export' => $f])])
        <ul class="card divide-y divide-gray-100 !py-1 text-sm">
            @foreach ($sales as $s)
                @php $t = $s->trade; $due = $t->total_paisa - (int) $t->voucher?->paid_paisa - ($used[(string) $t->getKey()] ?? 0); $kilos = FatSaleWords::kilos($s); @endphp
                <li><a href="{{ route('panel.fat_sales.show', $s->sale_key) }}" class="flex items-start justify-between gap-3 py-2.5"><span class="min-w-0"><span class="font-medium">{{ $t->unitRow->asset->name }}</span><span class="block text-gray-600">{{ implode(' · ', array_filter([Display::date($t->done_on), FatSaleWords::place($s), $t->party?->name])) }}</span>@if ($kilos !== '')<span class="block text-xs text-gray-600">{{ $kilos }}</span>@endif</span>
                    <span class="shrink-0 text-right font-semibold">{{ Money::show($t->total_paisa) }}@if ($due > 0)<span class="block text-xs font-normal text-amber-900">{{ __('fat_sales.left_then', ['sum' => Money::show($due)]) }}</span>@endif</span></a></li>
            @endforeach
        </ul>
    @endif
    @if (collect($buyers)->contains(fn ($b) => $b['paisa'] > 0))
        <section class="card mt-4"><h2 class="font-semibold">{{ __('fat_sales.debtors') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($buyers as $b)@if ($b['paisa'] > 0)<li class="flex justify-between gap-3 py-2"><span>{{ $b['name'] }}</span><span class="font-medium">{{ Money::show($b['paisa']) }}</span></li>@endif @endforeach</ul></section>
    @endif
</x-layouts.panel>
