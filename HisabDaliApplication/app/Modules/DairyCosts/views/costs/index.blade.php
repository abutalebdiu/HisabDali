{{-- M58.04 Costs by cow and of the whole farm (/panel/dairy_costs). Needs $period, $book (CowCosts::of), $formats. Added by hand (batch 35). --}}
@php use App\Modules\DairyCosts\Support\CowCosts; use App\Modules\Ledger\Support\Money; use App\Support\Display; $cols = [...CowCosts::PARTS, 'running']; $url = route('panel.dairy_costs.index'); $q = $period->query(); $rows = $book['rows']->filter(fn ($r) => $r->there || $r->money['running'] !== 0); @endphp
<x-layouts.panel :title="__('dairy_costs.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('dairy_costs.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('dairy_costs.intro') }}</p>
    @includeIf('dairy_cows::partials.nav', ['at' => 'costs'])
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    @include('dairy_costs::partials.period')
    @if ($book['running'] === 0 && $book['bought'] === 0)
        <p class="card mb-4 text-gray-600">{{ __('dairy_costs.none') }}</p>
    @else
        <section class="card mb-4 grid gap-3 sm:grid-cols-2"><div><p class="text-sm text-gray-600">{{ __('dairy_costs.whole_farm') }}</p><p class="text-2xl font-semibold">{{ Money::show($book['running']) }}</p>@if ($book['bought'] !== 0)<p class="text-xs text-gray-600">{{ __('dairy_costs.bought_apart', ['sum' => Money::show($book['bought'])]) }}</p>@endif</div>
            <div><p class="text-sm text-gray-600">{{ __('dairy_costs.litre') }}</p>@if ($book['per_litre'] === null)<p class="text-sm text-gray-600">{{ __('dairy_costs.litre_need') }}</p>@else<p class="text-2xl font-semibold">{{ Money::show($book['per_litre']) }}</p><p class="text-xs text-gray-600">{{ __('dairy_costs.litre_from', ['cost' => Money::show($book['running']), 'n' => Display::quantity(round($book['litres'], 1)), 'each' => Money::show($book['per_litre'])]) }} {{ __('dairy_costs.litre_note') }}</p>@endif</div></section>
        <ul class="mb-4 space-y-2 md:hidden">@foreach ($rows as $r)<li><a href="{{ route('panel.dairy_costs.show', ['cow' => $r->unit->getKey()] + $q) }}" class="card block !p-3 text-sm"><span class="flex justify-between gap-3"><span class="font-medium">{{ $r->unit->label() }}@if (! $r->there) <span class="text-xs font-normal text-gray-500">({{ __('dairy_costs.left') }})</span>@endif</span><span class="font-semibold">{{ Money::show($r->money['running']) }}</span></span><span class="text-xs text-gray-600">{{ collect(CowCosts::PARTS)->filter(fn ($c) => $r->money[$c] !== 0)->map(fn ($c) => __('dairy_costs.columns.'.$c).' '.Money::signed($r->money[$c]))->implode(' · ') }}</span></a></li>@endforeach
            <li class="card flex justify-between !p-3 text-sm font-semibold"><span>{{ __('dairy_costs.cows_sum') }}</span><span>{{ Money::show($book['cows']['running']) }}</span></li></ul>
        <div class="card mb-4 hidden overflow-x-auto p-0 text-sm md:block"><table class="w-full">
            <thead><tr class="border-b border-gray-200 text-left text-xs text-gray-500"><th class="px-3 py-2 font-medium">{{ __('dairy_costs.columns.name') }}</th>@foreach ($cols as $c)<th class="px-3 py-2 text-right font-medium">{{ __('dairy_costs.columns.'.$c) }}</th>@endforeach</tr></thead>
            <tbody class="divide-y divide-gray-100">@foreach ($rows as $r)<tr><td class="px-3 py-2"><a href="{{ route('panel.dairy_costs.show', ['cow' => $r->unit->getKey()] + $q) }}" class="font-medium hover:underline">{{ $r->unit->label() }}</a>@if (! $r->there) <span class="text-xs text-gray-500">({{ __('dairy_costs.left') }})</span>@endif</td>@foreach ($cols as $c)<td @class(['whitespace-nowrap px-3 py-2 text-right', 'font-semibold' => $c === 'running'])>{{ $r->money[$c] === 0 ? '' : Money::signed($r->money[$c]) }}</td>@endforeach</tr>@endforeach</tbody>
            <tfoot><tr class="border-t border-gray-200 font-semibold"><td class="px-3 py-2">{{ __('dairy_costs.cows_sum') }}</td>@foreach ($cols as $c)<td class="whitespace-nowrap px-3 py-2 text-right">{{ Money::signed($book['cows'][$c]) }}</td>@endforeach</tr></tfoot></table></div>
        <section class="card mb-4" aria-labelledby="loose"><h2 id="loose" class="font-semibold">{{ __('dairy_costs.loose') }}</h2>
            @if ($book['loose']->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('dairy_costs.no_loose') }}</p>
            @else<ul class="divide-y divide-gray-100 text-sm">@foreach ($book['loose'] as $l)<li class="flex justify-between gap-3 py-2"><span>{{ $l->name }}</span><span>{{ Money::signed($l->paisa) }}</span></li>@endforeach<li class="flex justify-between gap-3 py-2 font-semibold"><span>{{ __('dairy_costs.columns.running') }}</span><span>{{ Money::show($book['loose_sum']) }}</span></li></ul>@endif</section>
    @endif
    @if (Route::has('panel.expenses.create'))@allowed('core.ledger.expense.create')<p class="mb-3 print:hidden"><a href="{{ route('panel.expenses.create') }}" class="btn-secondary">{{ __('dairy_costs.write_loose') }}</a></p>@endallowed @endif
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.dairy_costs.index', $q + ['export' => $f])])
</x-layouts.panel>
