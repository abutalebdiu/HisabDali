{{-- M72.02 Coal burnt out of the own stock. Needs $options (seasons), $season, $lots, $lot, $goods (Uses::goods), $n, $today, $key, $mayBuy, $mayAdd. Added by hand (batch 42). --}}
@php $f = fn (string $k) => __('brick_costs.fields.'.$k); @endphp
<x-layouts.panel :title="__('brick_costs.use.title')">
    @allowed('commerce.brick.cost.view')<a href="{{ route('panel.brick_costs.index', array_filter(['season' => $season?->operation_id])) }}" class="btn-link !px-0">← {{ __('brick_costs.title') }}</a>@endallowed
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('brick_costs.use.title') }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('brick_costs.help.one_way') }}</p>
    @if ($mayBuy || $mayAdd)<p class="mb-3 flex flex-wrap gap-2">@if ($mayBuy)<a class="btn-secondary" href="{{ route('panel.purchases.create') }}">{{ __('brick_costs.use.buy') }}</a>@endif @if ($mayAdd)<a class="btn-secondary" href="{{ route('panel.items.create') }}">{{ __('brick_costs.use.add') }}</a>@endif</p>@endif
    @if ($season === null)@include('brick_costs::partials.no_season')
    @elseif ($goods['items'] === [])<p class="card max-w-2xl text-gray-600">{{ __('brick_costs.none.goods') }}</p>
    @else
        <form method="POST" action="{{ route('panel.brick_costs.use.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
            @foreach (['form', 'rows', 'goods'] as $e)@error($e)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            <div class="space-y-2">@for ($i = 0; $i < $n; $i++)
                <div class="grid grid-cols-[1fr_5.5rem_7rem] gap-2"><x-form.select :name="'goods['.$i.'][item_id]'" :options="$goods['items']" :aria-label="$f('item')" /><x-form.number :name="'goods['.$i.'][qty]'" :decimals="3" :aria-label="$f('how_much')" :placeholder="$f('how_much')" /><x-form.select :name="'goods['.$i.'][unit_id]'" :options="$goods['units']" :aria-label="$f('unit')" /></div>
            @endfor</div>
            <p class="help">{{ __('brick_costs.help.unit') }}</p>
            <x-form.date name="day" :label="$f('day')" :value="$today" :max="$today" required />
            <div class="grid gap-3 sm:grid-cols-2"><x-form.select name="season" :label="$f('season')" :options="$options" :value="$season->operation_id" required />@if ($lots !== [])<x-form.select name="lot" :label="$f('lot')" :options="$lots" :value="$lot" :help="__('brick_costs.help.lot')" />@endif</div>
            <x-form.text name="words" :label="$f('words')" maxlength="300" />
            <button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ __('brick_costs.use.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
