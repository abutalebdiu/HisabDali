{{-- M71.02, M71.04 Writing a sawing, furniture for the showroom or goods used on an order. Needs $kind, $have, $made, $out, $planks, $leftovers, $goods, $orders, $order, $stores, $mainStore, $today, $rows, $formKey. Added by hand (batch 42). --}}
@php $leftOpen = $errors->has('left*') || (is_array(old('left')) && old('left') !== []); $missing = $out === [] || ($kind === 'saw' && $planks === []) || ($kind === 'show' && $goods === []); $mayAdd = \App\Support\Access\Access::allowsAny(['core.inventory.item.create', 'core.inventory.item.update']); @endphp
<x-layouts.panel :title="__('furniture_makes.write.'.$kind)">
    <a href="{{ route('panel.furniture_makes.index') }}" class="btn-link !px-0">← {{ __('furniture_makes.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('furniture_makes.write.'.$kind) }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('furniture_makes.intro.'.$kind) }}</p>

    @if ($kind === 'use' && $orders === [])<p class="card max-w-3xl">{{ __('furniture_makes.no_orders') }} @allowed('commerce.furniture.order.manage')<a href="{{ route('panel.furniture_orders.create') }}" class="btn-link !px-0">{{ __('furniture_orders.new') }}</a>@endallowed</p>
    @elseif ($missing)
        <div class="card max-w-3xl"><p>{{ __('furniture_makes.first.'.$kind) }}</p>@if ($mayAdd)<p class="mt-2"><a class="btn-secondary" href="{{ route('panel.furniture_goods.create', ['kind' => $kind === 'saw' ? ($out === [] ? 'log' : 'wood') : ($kind === 'show' && $goods === [] ? 'made' : 'wood')]) }}">+ {{ __('furniture_goods.add') }}</a></p>@endif</div>
    @else
    <form method="POST" action="{{ route('panel.furniture_makes.store') }}" class="max-w-3xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $formKey }}"><input type="hidden" name="kind" value="{{ $kind }}">

        @if ($kind === 'use')<section class="card"><x-form.select name="operation_id" :label="__('furniture_makes.fields.operation_id')" :options="$orders" :value="$order" required /></section>@endif
        @if ($kind === 'show')<section class="card grid gap-4 sm:grid-cols-2"><x-form.select name="item_id" :label="__('furniture_makes.fields.item_id')" :options="$goods" :value="$made['item_id']" required /><x-form.number name="qty" :label="__('furniture_makes.fields.qty')" :decimals="0" :value="$made['qty']" class="text-lg" required /></section>@endif

        <section class="card space-y-3"><h2 class="font-semibold">{{ __('furniture_makes.out.'.$kind) }}</h2>
            @include('furniture_makes::partials.rows', ['field' => 'out', 'options' => $out, 'rows' => $kind === 'saw' ? 2 : $rows, 'have' => $have['out'], 'sizes' => ['girth', 'width', 'thick']])
            <p class="help">{{ __('furniture_makes.own_unit') }}</p></section>

        @if ($kind === 'saw')
            <section class="card space-y-3"><h2 class="font-semibold">{{ __('furniture_makes.in') }}</h2>
                @include('furniture_makes::partials.rows', ['field' => 'in', 'options' => $planks, 'rows' => 3, 'have' => $have['in'], 'sizes' => ['width', 'thick']])
                <p class="help">{{ __('furniture_makes.in_help') }}</p></section>
            <details class="card" @if ($leftOpen) open @endif><summary class="cursor-pointer font-medium text-emerald-700">{{ __('furniture_makes.left') }}</summary>
                <p class="help my-2">{{ __('furniture_makes.left_help') }}</p>
                @if ($leftovers === [])<p class="text-sm">{{ __('furniture_makes.left_none') }}</p>@else @include('furniture_makes::partials.rows', ['field' => 'left', 'options' => $leftovers, 'rows' => 2, 'have' => [], 'sizes' => [], 'taka' => true])@endif</details>
            @if ($errors->has('more_ok') || old('more_ok'))<label class="card flex min-h-11 items-start gap-2 border-amber-300 bg-amber-50"><input type="checkbox" name="more_ok" value="1" class="mt-1 h-5 w-5" @checked(old('more_ok') === '1')> <span>{{ __('furniture_makes.more_ok') }}@error('more_ok')<span class="error block">{{ $message }}</span>@enderror</span></label>@endif
        @endif

        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.date name="day" :label="__('furniture_makes.fields.day')" :value="$today" :max="$today" required />
            @if ($stores !== [])<x-form.select name="store_id" :label="__('furniture_makes.fields.store_id')" :options="$stores" :value="$mainStore" />@endif
            <div class="sm:col-span-2"><x-form.text name="note" :label="__('furniture_makes.fields.note')" maxlength="200" /></div>
        </section>
        <button type="submit" class="btn-primary">{{ __('furniture_makes.save') }}</button>
        <p class="help">{{ __('furniture_makes.after.'.$kind) }}</p>
    </form>
    @endif
</x-layouts.panel>
