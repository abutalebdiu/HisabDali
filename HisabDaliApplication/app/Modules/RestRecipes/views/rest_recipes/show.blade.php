{{-- M82.03 One dish: what it needs, what a plate of each size costs beside its price, how many plates the stock is enough for. Needs $dish, $sizes, $anchor, $recipe, $f, $versions, $mayManage. Added by hand (batch 46). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Access\CurrentBusiness; use App\Support\Display; $b = CurrentBusiness::get(); @endphp
<x-layouts.panel :title="__('rest_recipes.of', ['name' => $dish->title()])">
    <a href="{{ route('panel.rest_recipes.index') }}" class="btn-link !px-0">← {{ __('rest_recipes.title') }}</a>
    <div class="mb-3 mt-1 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('rest_recipes.of', ['name' => $dish->title()]) }}</h1>@if ($recipe)<p class="text-sm text-gray-600">{{ __('rest_recipes.for', ['qty' => Display::quantity($recipe->yield_qty).' '.$anchor->item->unitSymbol().' '.$anchor->sizeWord()]) }}</p>@endif</div>
        @if ($mayManage)<a href="{{ route('panel.rest_recipes.edit', $dish) }}" class="btn-primary">{{ __($recipe ? 'ui.edit' : 'rest_recipes.write') }}</a>@endif
    </div>
    @if ($f === null)<p class="card max-w-xl text-gray-600">{{ __('rest_recipes.none_yet') }}</p>
    @elseif ($f['broken'])<p class="card max-w-3xl text-red-700" role="status">{{ __('rest_recipes.broken') }}</p>
    @else
        <p class="card mb-4 max-w-3xl"><span class="font-semibold">{{ $f['most'] > 0 ? __('rest_recipes.enough', ['n' => Display::number($f['most'])]) : __('rest_recipes.enough_none', ['name' => $f['first']?->name]) }}</span>@if ($f['most'] > 0 && $f['first']) <span class="block text-sm text-gray-600">{{ __('rest_recipes.first_out', ['name' => $f['first']->name]) }}</span>@endif</p>
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('rest_recipes.cost_title') }}</h2>
            <table class="mt-2 w-full text-sm"><thead><tr class="text-left text-gray-600"><th class="py-1 font-normal">{{ __('rest_recipes.table.size') }}</th><th class="py-1 text-right font-normal">{{ __('rest_recipes.table.cost') }}</th><th class="py-1 text-right font-normal">{{ __('rest_recipes.table.price') }}</th><th class="py-1 text-right font-normal">{{ __('rest_recipes.table.left') }}</th></tr></thead>
                <tbody>@foreach ($sizes->where('in_use', true) as $s)@php $x = $f['sizes'][(string) $s->item_id]; @endphp<tr class="border-t border-gray-100 align-top"><td class="py-2">{{ $s->sizeWord() }}@if ($s->size !== 'full')<span class="block text-xs text-gray-600">{{ __('rest_recipes.share', ['share' => Display::quantity($s->share)]) }}</span>@endif</td><td class="py-2 text-right font-semibold">{{ $x['cost'] === null ? '' : Money::show($x['cost']) }}</td><td class="py-2 text-right">{{ $x['price'] > 0 ? Money::show($x['price']) : __('rest_menu.no_price') }}</td><td @class(['py-2 text-right', 'text-red-700' => ($x['left'] ?? 0) < 0])>@if ($x['left'] !== null){{ Money::signed($x['left']) }}<span class="block text-xs">{{ Display::digits($x['percent']) }}%</span>@endif</td></tr>@endforeach</tbody></table>
            @if ($f['unpriced'] !== [])<p class="mt-2 text-sm text-amber-800">{{ __('rest_recipes.unpriced', ['list' => implode(', ', $f['unpriced'])]) }}</p>@endif
            <p class="help">{{ __('rest_recipes.cost_help') }}</p>
        </section>
        <section class="card mb-4 max-w-3xl !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('rest_recipes.things') }}</h2><ul class="divide-y divide-gray-100 text-sm">
            @foreach ($f['lines'] as $l)<li class="flex justify-between gap-3 px-4 py-2"><span>{{ $l['item']->name }}<span class="block text-gray-600">{{ __('dish_uses.waits.have', ['qty' => StockQty::text($l['item'], $l['item']->stockQty(), $b)]) }}</span></span><span class="shrink-0 text-right"><span class="font-semibold">{{ Display::quantity(Num::format($l['qty'], 3)) }} {{ $l['unit'] }}</span>@if ($l['paisa'] !== null)<span class="block text-gray-600">{{ Money::show($l['paisa']) }}</span>@endif</span></li>@endforeach
        </ul></section>
    @endif
    @if ($recipe?->method)<section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('bake_recipes.method') }}</h2><p class="mt-1 whitespace-pre-line text-sm text-gray-700">{{ $recipe->method }}</p></section>@endif
    @if ($versions->isNotEmpty())<details class="card mb-4 max-w-3xl text-sm"><summary class="cursor-pointer font-medium text-emerald-700">{{ __('rest_recipes.versions', ['n' => Display::number($versions->count())]) }}</summary>
        @foreach ($versions as $v)<p class="mt-3 font-medium">{{ Display::date($v->created_at) }} · {{ __('rest_recipes.for', ['qty' => Display::quantity($v->yield_qty).' '.$anchor->item->unitSymbol()]) }}</p><p class="text-gray-600">{{ $v->lines->map(fn ($l) => $l->item?->name.' '.Display::quantity($l->qty).' '.(app()->getLocale() === 'en' ? $l->unit?->name_en : $l->unit?->name_bn))->implode(', ') }}</p>@endforeach</details>@endif
    @if ($mayManage && $recipe)<form method="POST" action="{{ route('panel.rest_recipes.stop', $dish) }}">@csrf<button type="submit" class="btn-danger">{{ __('rest_recipes.stop') }}</button><p class="help max-w-3xl">{{ __('rest_recipes.stop_help') }}</p></form>@endif
</x-layouts.panel>
