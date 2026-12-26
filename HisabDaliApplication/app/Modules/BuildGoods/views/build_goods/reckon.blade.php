{{-- M64.01 "How much is it?": a quantity in all units with the price; the scale beside the book. Works without javascript. Needs $goods, $good, $units, $unit, $typed, $wrong, $answer. Written by hand (batch 38). --}}
@php use App\Modules\BuildGoods\Support\BuildUnits; use App\Modules\BuildGoods\Support\Reckoner; use App\Modules\Stock\Support\Num; use App\Support\Display; @endphp
<x-layouts.panel :title="__('build_goods.nav.reckon')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('build_goods.nav.reckon') }}</h1>
    @include('build_goods::partials.nav', ['at' => 'reckon'])
    @if ($good === null)
        <p class="card max-w-2xl text-gray-600">{{ __('build_goods.none') }}</p>
    @else
        <form method="GET" action="{{ route('panel.build_goods.reckon') }}" class="card max-w-2xl space-y-4">
            <div><label for="item" class="label">{{ __('build_goods.fields.item_id') }}</label>
                <div class="flex gap-2"><select id="item" name="item" class="input" onchange="this.form.unit.disabled = true; this.form.submit()">@foreach ($goods as $g)<option value="{{ $g->item_id }}" @selected($g->is($good))>{{ $g->item->name }}</option>@endforeach</select><noscript><button type="submit" class="btn-secondary">{{ __('build_goods.show') }}</button></noscript></div></div>
            <div class="grid grid-cols-2 gap-3">
                <div><label for="qty" class="label">{{ __('build_goods.reckon.qty') }}</label><input id="qty" name="qty" value="{{ Display::digits($typed['qty']) }}" inputmode="decimal" autocomplete="off" class="input text-xl"></div>
                <div><label for="unit" class="label">{{ __('build_goods.unit') }}</label><select id="unit" name="unit" class="input">@foreach ($units as $id => $u)<option value="{{ $id }}" @selected((string) $id === (string) $unit)>{{ BuildUnits::word($u['key']) }}</option>@endforeach</select></div>
            </div>
            @if (collect($units)->contains('key', 'kg'))<div><label for="scale" class="label">{{ __('build_goods.reckon.scale') }}</label><input id="scale" name="scale" value="{{ Display::digits($typed['scale']) }}" inputmode="decimal" autocomplete="off" class="input"><p class="help">{{ __('build_goods.reckon.scale_help') }}</p></div>@endif
            @if ($wrong)<p class="error">{{ __('build_goods.errors.number') }}</p>@endif
            <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('build_goods.reckon.button') }}</button>
        </form>
        @if ($answer !== null)
            <section class="card mt-4 max-w-2xl" aria-live="polite">
                <h2 class="font-semibold">{{ $good->item->name }}: {{ Display::quantity($answer['typed']['qty']) }} {{ $answer['typed']['name'] }}</h2>
                @if ($answer['total'] !== null)<p class="mt-1 text-2xl font-semibold">{{ Reckoner::money($answer['total']) }}</p>@endif
                <table class="table mt-3"><thead><tr><th>{{ __('build_goods.reckon.same') }}</th><th class="text-right">{{ __('build_goods.reckon.one') }}</th></tr></thead><tbody>
                    @foreach ($answer['rows'] as $row)<tr><td class="font-medium">{{ Display::quantity($row['qty']) }} {{ $row['name'] }}</td><td class="text-right">{{ Reckoner::money($row['one']) ?: '—' }}</td></tr>@endforeach
                </tbody></table>
                <p class="help">{{ __('build_goods.reckon.round') }}</p>
                @if ($answer['book'])
                    @php $book = $answer['book']; @endphp
                    <div class="mt-3 border-t border-gray-100 pt-3 text-sm"><p>{{ __('build_goods.reckon.book', ['kg' => Display::quantity(Num::format($book['kg'], 3)), 'scale' => Display::quantity(Num::format($book['scale'], 3))]) }}</p>
                        <p class="font-medium">{{ $book['more'] === 0 ? __('build_goods.reckon.equal') : __('build_goods.reckon.'.($book['more'] > 0 ? 'more' : 'less'), ['kg' => Display::quantity(Num::format(abs($book['more']), 3)), 'percent' => Display::number(rtrim(rtrim($book['percent'], '0'), '.') ?: '0')]) }}</p>
                        @if ($book['metre'] && $book['more'] !== 0)<p>{{ __('build_goods.reckon.metre', ['kg' => Display::number(rtrim(rtrim($book['metre'], '0'), '.'))]) }} @allowed('core.inventory.item.update')<a href="{{ route('panel.build_goods.edit', ['good' => $good->item_id, 'kg_metre' => $book['metre']]) }}" class="btn-link !px-0">{{ __('build_goods.reckon.take') }}</a>@endallowed</p>@endif
                    </div>
                @endif
            </section>
        @endif
    @endif
</x-layouts.panel>
