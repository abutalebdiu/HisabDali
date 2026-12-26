{{-- M59.01 One animal: what it is, weight and growth, and the pages of the others about it (weights, costs, vaccines, sale, profit), pictures, leaving. Needs $unit, $fat, $figures, $estimates, $trade, $money, $waiting, $photos, $room, $records, $mayRemove, $priceLater, $left, $today. Added by hand (batch 36). --}}
@php
    use App\Modules\DairyCows\Support\CowList; use App\Modules\FatCattle\Controllers\FatLeaveController; use App\Modules\FatCattle\Support\FatCattle; use App\Modules\FatCattle\Support\FatList; use App\Modules\Ledger\Support\Money; use App\Modules\Livestock\Support\UnitFigures; use App\Modules\Livestock\Support\Units; use App\Support\Access\Access; use App\Support\Display;
    $asset = $unit->asset; $here = $asset->isActive(); $kg = fn ($v, bool $guess = false) => __('fat_weights.kg', ['n' => Display::quantity($v)]).($guess ? ' '.__('fat_weights.estimate') : '');
    $cells = [[__('fat_cattle.show.days'), __('fat_cattle.card.n_days', ['n' => Display::number(FatList::days($unit))])]];
    if ($age = UnitFigures::ageOf($unit)) $cells[] = [__('fat_cattle.show.age'), $age];
    if ($figures['first'] !== null) $cells[] = [__('fat_weights.first'), $kg($figures['first'], $estimates['first'])];
    if ($figures['last'] !== null && $figures['days'] > 0) { $cells[] = [__('fat_weights.last'), $kg($figures['last'], $estimates['last'])]; $cells[] = [__('fat_weights.gain'), $kg($figures['gain'], in_array(true, $estimates, true))]; }
    if ($money && $trade) $cells[] = [__('fat_cattle.fields.price'), Money::show($trade->total_paisa)];
    if ($money && $trade && $fat?->bought_kg) $cells[] = [__('fat_cattle.show.per_kg'), Money::show((int) round($trade->total_paisa / $fat->bought_kg))];
    $bought = $trade ? array_filter(['toll' => $trade->toll_paisa, 'broker' => $trade->broker_paisa, 'transport' => $trade->transport_paisa]) : [];
@endphp
<x-layouts.panel :title="$asset->name">
    <a href="{{ route('panel.fat_cattle.index', $here ? [] : ['show' => 'gone']) }}" class="btn-link !px-0">← {{ __('fat_cattle.title') }}</a>
    <div class="mb-3 mt-1 flex items-start gap-3">
        @if ($unit->photo_path)<img src="{{ route('panel.livestock.photo', $unit) }}" alt="{{ __('dairy_cows.photos.alt', ['name' => $asset->name]) }}" class="h-24 w-24 shrink-0 rounded-xl object-cover">@endif
        <div class="min-w-0 flex-1">
            <h1 class="text-xl font-semibold sm:text-2xl">{{ $asset->name }}</h1>
            <p class="text-sm text-gray-600">{{ implode(' · ', array_filter([$unit->tag && $unit->tag !== $asset->name ? $unit->tag : null, $asset->code, $unit->kindName(), FatCattle::sortName($unit), $unit->breed, $unit->colour, $fat?->teeth])) }}</p>
            <p class="text-sm text-gray-600">{{ __('livestock.gots.'.$unit->got) }} · {{ Display::date($unit->got_on) }}@if ($fat?->place) · {{ implode(': ', array_filter([__('fat_cattle.places.'.$fat->place), $fat->place_name])) }}@endif @if ($fat?->lot) · <a class="underline" href="{{ route('panel.fat_cattle.index', ['lot' => $fat->fat_lot_id]) }}">{{ $fat->lot->name }}</a>@endif</p>
            @if ($money && $fat?->price_words)<p class="text-sm text-gray-600">{{ __('fat_cattle.fields.price_words') }}: {{ $fat->price_words }}</p>@endif
        </div>
        @if ($here)@allowed('agri.livestock.unit.manage')<a href="{{ route('panel.fat_cattle.edit', $unit) }}" class="btn-secondary shrink-0">{{ __('ui.edit') }}</a>@endallowed @endif
    </div>
    @if (! $here)<p class="card mb-4 text-sm text-gray-700" role="status">{{ CowList::left([(string) $unit->getKey()])[(string) $unit->getKey()] ?? $asset->status_reason }}@if ($asset->status_on) · {{ Display::date($asset->status_on) }}@endif</p>@endif
    @include('livestock::partials.waiting')
    <dl class="mb-4 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">@foreach ($cells as [$word, $value])<div class="card !p-3"><dt class="text-xs text-gray-600">{{ $word }}</dt><dd class="font-semibold">{{ $value }}</dd></div>@endforeach</dl>
    @if ($money && $trade)<p class="mb-4 text-sm text-gray-700">@foreach ($bought as $k => $paisa){{ __('fat_buys.sums.'.$k) }}: {{ Money::show($paisa) }} · @endforeach<a class="underline" href="{{ route('panel.livestock_books.trades.show', $trade) }}">{{ __('fat_cattle.show.money_page') }}</a>@if ($fat?->buy) · <a class="underline" href="{{ route('panel.fat_buys.show', $fat->buy) }}">{{ __('fat_cattle.show.buy_page') }}</a>@endif</p>@endif
    @if ($priceLater)<p class="card mb-4 max-w-3xl text-sm">{{ __('dairy_cows.show.price_later') }} <a class="underline" href="{{ route('panel.livestock_books.trades.create', ['kind' => 'buy', 'of' => Units::key($unit)]) }}">{{ __('dairy_cows.show.price_write') }}</a></p>@endif

    @includeIf('fat_sales::partials.animal', ['unit' => $unit])
    @includeIf('buyer_advances::partials.animal', ['unit' => $unit])
    @includeIf('fat_weights::partials.animal', ['unit' => $unit])
    @includeIf('fat_costs::partials.animal', ['unit' => $unit])
    @includeIf('care_plans::partials.of', ['of' => $unit])
    @includeIf('fat_profit::partials.animal', ['unit' => $unit])
    @include('dairy_cows::partials.photos', ['cow' => $unit, 'home' => 'panel.fat_cattle'])

    @if ($records->isNotEmpty())<section class="card mb-4" aria-labelledby="last"><h2 id="last" class="font-semibold">{{ __('dairy_cows.show.records') }}</h2>
        <ul class="divide-y divide-gray-100 text-sm">@foreach ($records as $r)<li @class(['flex justify-between gap-3 py-2', 'text-gray-500' => $r->isCancelled()])><a class="min-w-0 hover:underline" href="{{ route('panel.livestock.records.show', $r) }}"><span class="font-medium">{{ __('livestock.records.'.$r->kind) }}</span> @include('livestock::partials.what')@if ($r->isCancelled()) ({{ __('dairy_cows.show.cancelled') }})@endif</a><span class="shrink-0 text-gray-600">{{ Display::date($r->done_on) }}</span></li>@endforeach</ul>
        <a href="{{ route('panel.livestock.records.index', ['of' => Units::key($unit)]) }}" class="btn-link !px-0">{{ __('dairy_cows.show.all_records') }}</a></section>@endif
    @if ($asset->notes)<p class="card mb-4 whitespace-pre-line text-sm text-gray-700">{{ $asset->notes }}</p>@endif

    @if ($here)
        @if (FatLeaveController::hows() !== [])<p class="mb-4"><a class="btn-secondary" href="{{ route('panel.fat_cattle.leave', $unit) }}">{{ __('fat_cattle.show.leave') }}</a></p>@endif
        @if ($mayRemove)@allowed('agri.livestock.unit.manage')
            <details class="card max-w-2xl" @error('reason') open @enderror><summary class="cursor-pointer font-medium text-red-700">{{ __('dairy_cows.show.remove') }}</summary>
                <form method="POST" action="{{ route('panel.fat_cattle.remove', $unit) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.textarea name="reason" :label="__('dairy_cows.fields.remove_reason')" required maxlength="200" :help="__('dairy_cows.help.remove')" /><button type="submit" class="btn-danger">{{ __('dairy_cows.show.remove') }}</button></form></details>
        @endallowed @endif
    @elseif ($left && Access::allows($left->kind === 'death' ? 'agri.livestock.record.cancel' : 'agri.livestock.money.reverse'))
        <details class="card max-w-2xl" @error('reason') open @enderror><summary class="cursor-pointer font-medium">{{ __('dairy_cows.leave.back_title') }}</summary>
            <form method="POST" action="{{ route('panel.fat_cattle.back', $unit) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.textarea name="reason" :label="__('dairy_cows.fields.reason')" required maxlength="200" :help="__('dairy_cows.help.back')" /><button type="submit" class="btn-primary">{{ __('dairy_cows.leave.back') }}</button></form></details>
    @endif
</x-layouts.panel>
