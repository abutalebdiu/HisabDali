{{-- M67.02 "আসলে কত লাগল": materials of each good before it is written; asked for where there is no recipe. Who may not read recipes sees no figure of one. Needs $day, $make, $goods, $recipes, $sees, $lines, $materials, $units, $short, $mayShort, $free, $makers, $maker, $note, $formKey. Added by hand (batch 40). --}}
@php use App\Modules\Stock\Support\Num; use App\Support\Access\Access; use App\Support\Display; $q = fn (int $milli) => Display::quantity(Num::format($milli, 3)); @endphp
<x-layouts.panel :title="__('bake_batches.review.title')">
    <a href="{{ route('panel.bake_batches.index', ['day' => $day]) }}" class="btn-link !px-0">← {{ __('bake_batches.review.back') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('bake_batches.review.title') }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ Display::date(\Carbon\CarbonImmutable::parse($day)) }} · {{ __('bake_batches.review.intro') }}</p>

    @if ($short !== [])
        <section class="card mb-4 max-w-3xl border-amber-300 bg-amber-50 text-sm" role="status"><h2 class="font-semibold">{{ __('bake_batches.short_title') }}</h2><ul class="mt-1 list-disc pl-5">@foreach ($short as $line)<li>{{ $line }}</li>@endforeach</ul>
            <p class="mt-2">{{ __($mayShort ? 'bake_batches.short_may' : 'bake_batches.short_no') }}@if (Route::has('panel.purchases.create') && Access::allows('core.purchase.purchase.create')) <a class="underline" href="{{ route('panel.purchases.create') }}">{{ __('bake_goods.bought') }}</a>@endif</p></section>
    @endif

    <form method="POST" action="{{ route('panel.bake_batches.store') }}" class="max-w-3xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $formKey }}"><input type="hidden" name="day" value="{{ $day }}">
        @error('day')<p class="error">{{ $message }}</p>@enderror @error('rows')<p class="error">{{ $message }}</p>@enderror
        @foreach ($make as $id => $qty)
            @php $good = $goods[$id]; $has = isset($recipes[$id]); $mine = $lines[$id] ?? []; $have = array_map(fn (array $l) => ['item_id' => (string) $l['item']->getKey(), 'qty' => Num::format($l['qty'], 3), 'unit_id' => $l['unit_id']], $mine);
                $options = $materials->reject(fn ($g) => (string) $g->item_id === $id)->mapWithKeys(fn ($g) => [(string) $g->item_id => $g->item->name])->all(); foreach ($mine as $l) { $options[(string) $l['item']->getKey()] ??= $l['item']->name; } @endphp
            <section class="card space-y-3"><h2 class="font-semibold">{{ __('bake_batches.review.make', ['name' => $good->item->name, 'qty' => $q($qty).' '.$good->item->unitSymbol()]) }}</h2>
                <input type="hidden" name="rows[{{ $id }}][qty]" value="{{ Num::format($qty, 3) }}">
                @foreach (['qty', 'lines', 'item_id'] as $k)@error('rows.'.$id.'.'.$k)<p class="error">{{ $message }}</p>@enderror @endforeach
                @if ($has && ! $sees)<p class="text-sm text-gray-600">{{ __('bake_batches.review.hidden') }}</p>
                @else
                    @if (! $has)<p class="text-sm text-gray-600">{{ __('bake_batches.review.free') }} @allowed('commerce.bakery.recipe.manage')<a class="underline" href="{{ route('panel.bake_recipes.create', ['item' => $id]) }}">{{ __('bake_batches.review.write_recipe') }}</a>@endallowed</p>@endif
                    <input type="hidden" name="rows[{{ $id }}][lined]" value="1">
                    @include('bake_recipes::bake_recipes._lines', ['field' => 'rows['.$id.'][lines]', 'rows' => count($have) + ($has ? 1 : $free), 'materials' => $options, 'have' => $have])
                @endif
                @if ($makers !== [])<div class="max-w-xs"><x-form.select :name="'rows['.$id.'][maker_party_id]'" :label="__('bake_batches.fields.maker_party_id')" :options="$makers" :value="$maker" /></div>@endif
            </section>
        @endforeach
        <x-form.text name="note" :label="__('bake_batches.fields.note')" :value="$note" maxlength="200" />
        <button type="submit" class="btn-primary">{{ __('bake_batches.save') }}</button>
    </form>
</x-layouts.panel>
