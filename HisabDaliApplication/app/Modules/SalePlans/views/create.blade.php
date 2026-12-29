{{-- M63.05 A sale by instalments, or instalments for a credit sale that is there (/panel/sale_plans/create?sale=…). The first press shows the days, the second writes. The price typed is the price of the sale; no percent is reckoned. Needs what SalePlanController::create gives. Added by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\SalePlans\Support\PlanSettings; use App\Support\Display; $shown = $rows !== []; @endphp
<x-layouts.panel :title="__('sale_plans.new')">
    <a href="{{ $sale ? route('panel.sales.show', $sale) : route('panel.sale_plans.index') }}" class="btn-link !px-0">← {{ $sale ? __('sale_plans.show.sale') : __('sale_plans.title') }}</a>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('sale_plans.new') }}</h1>
    <form method="POST" action="{{ route('panel.sale_plans.store') }}" class="max-w-3xl" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error mb-3">{{ $message }}</p>@enderror
        @if ($sale)<input type="hidden" name="sale_id" value="{{ $sale->getKey() }}"><p class="card mb-4">{{ __('sale_plans.form.sale', ['number' => $sale->number, 'name' => $sale->party->name, 'sum' => Money::show($open)]) }}</p>
        @else
            <section class="card mb-4 space-y-3"><h2 class="font-semibold">{{ __('sale_plans.form.who') }}</h2>@include('used_phones::partials.who', ['label' => __('sale_plans.fields.party_id')])</section>
            <section class="card mb-4 space-y-3"><h2 class="font-semibold">{{ __('sale_plans.form.goods') }}</h2><p class="help">{{ __($phones ? 'sale_plans.form.goods_help' : 'sale_plans.form.goods_help_furniture') }}</p>
                @for ($i = 0; $i < $lines; $i++)
                    @if ($i === 1)<details @if (is_array(old('items')) && collect(old('items'))->slice(1)->contains(fn ($r) => is_array($r) && array_filter($r))) open @endif class="rounded-lg border border-gray-200 px-3 py-2"><summary class="cursor-pointer text-sm font-medium text-emerald-800">{{ __('sale_plans.form.more_goods') }}</summary>@endif
                    <div class="grid gap-3 py-2 sm:grid-cols-2">@if ($phones)<x-form.text :name="'items['.$i.'][number]'" :label="__('sale_plans.fields.number')" maxlength="200" autocomplete="off" />@endif<div @class(['sm:col-span-2' => ! $phones])><x-form.select :name="'items['.$i.'][item_id]'" :label="__($phones ? 'sale_plans.fields.item_id' : 'sale_plans.fields.items')" :options="$goods" :value="$i === 0 ? $item : null" /></div>
                        <x-form.number :name="'items['.$i.'][price]'" :label="__('sale_plans.fields.price')" /><x-form.number :name="'items['.$i.'][qty]'" :label="__('sale_plans.fields.qty')" :value="$i === 0 ? 1 : null" :decimals="0" /></div>
                    @if ($i > 0 && $i === $lines - 1)</details>@endif
                @endfor
                <x-form.number name="cash_price" :label="__('sale_plans.fields.cash_price')" :help="__('sale_plans.form.cash_help')" /></section>
            <section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('sale_plans.form.down') }}</h2><div class="grid grid-cols-2 gap-3"><x-form.number name="down" :label="__('sale_plans.fields.down')" /><x-form.select name="account_id" :label="__('sale_plans.fields.account_id')" :options="$accounts" :value="$cash" /></div>
                @error('override_reason')<div class="mt-2"><x-form.text name="override_reason" :label="__('sale_plans.fields.override_reason')" maxlength="200" /></div>@enderror</section>
        @endif
        <section class="card mb-4 space-y-3"><h2 class="font-semibold">{{ __('sale_plans.form.days') }}</h2>
            <div class="grid gap-3 sm:grid-cols-3"><x-form.number name="count" :label="__('sale_plans.fields.count')" :decimals="0" /><x-form.select name="freq" :label="__('sale_plans.fields.freq')" :options="__('sale_plans.freqs')" value="monthly" /><x-form.date name="first_on" :label="__('sale_plans.fields.first_on')" :value="$first" /></div>
            <p class="help">{{ __('sale_plans.form.days_help') }}</p><button type="submit" name="show" value="1" @class(['btn-primary' => ! $shown, 'btn-secondary' => $shown])>{{ __($shown ? 'sale_plans.form.show_again' : 'sale_plans.form.show') }}</button></section>
        @if ($shown)
            <section id="rows" class="card mb-4"><h2 class="font-semibold">{{ __('sale_plans.form.rows') }}</h2>@include('sale_plans::partials.rows')</section>
        @elseif ($errors->has('rows'))<p class="error mb-3">{{ $errors->first('rows') }}</p>@endif
        <details class="card mb-4" @if ($errors->hasAny(['guarantor.*', 'remind_days', 'note'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('sale_plans.form.more') }}</summary><div class="mt-2 space-y-3">@include('sale_plans::partials.more', ['plan' => null])</div></details>
        @if ($shown)<button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __($sale ? 'sale_plans.form.save_plan' : 'sale_plans.form.save') }}</button>@endif
    </form>
</x-layouts.panel>
