{{--
    M62.02 A new order (/panel/tailor_orders/create?party=…&q=…): the customer
    first (a page load, so the last measurements are known), then the clothes,
    the days and the money, on one page. Works without the script: "boxes"
    brings the boxes for the measurements. Needs OrderForm::data(), $party,
    $words, $found, $key, $name, $mobile, $accounts, $cash. Added by hand (batch 37).
--}}
@php use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('tailor_orders.new')">
    <a href="{{ route('panel.tailor_orders.index') }}" class="btn-link !px-0">← {{ __('tailor_orders.title') }}</a>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('tailor_orders.new') }}</h1>
    @if ($garments->isEmpty())
        <p class="card max-w-3xl">{{ __('tailor_measures.garments.none') }} <a href="{{ route('panel.tailor_garments.index') }}" class="btn-link">{{ __('tailor_garments.title') }}</a></p>
    @else
    <section class="card mb-4 max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('tailor_orders.form.customer') }}</h2>
        @if ($party)
            <p class="font-medium">{{ $party->name }} <a href="{{ route('panel.tailor_orders.create') }}" class="ml-2 text-sm font-normal underline">{{ __('tailor_orders.form.other') }}</a></p>
            @if ($has !== [])<p class="mt-1 text-sm text-gray-700">{{ __('tailor_orders.form.has', ['list' => implode(', ', $has)]) }}</p>@endif
        @else
            <form method="GET" action="{{ route('panel.tailor_orders.create') }}" class="flex items-end gap-2" role="search"><div class="min-w-0 flex-1"><label for="find_q" class="label">{{ __('tailor_orders.form.find') }}</label><input type="search" id="find_q" name="q" value="{{ $words }}" maxlength="60" class="input"></div><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
            @if ($found === [])<p class="mt-2 text-sm text-gray-600">{{ __('tailor_orders.form.nobody') }}</p>
            @elseif ($found)<ul class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-200">@foreach ($found as $id => $label)<li><a href="{{ route('panel.tailor_orders.create', ['party' => $id]) }}" class="block px-3 py-3 hover:bg-gray-50">{{ $label }}</a></li>@endforeach</ul>@endif
        @endif
    </section>

    <form method="POST" action="{{ route('panel.tailor_orders.store') }}" class="max-w-3xl" novalidate data-tailor>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}">
        @if ($party)<input type="hidden" name="party_id" value="{{ $party->getKey() }}">
        @else
            <section class="card mb-4"><div class="grid gap-3 sm:grid-cols-2"><x-form.text name="name" :label="__('tailor_orders.fields.name')" :value="$name" maxlength="100" required /><x-form.mobile name="mobile" :label="__('tailor_orders.fields.mobile')" :value="$mobile" /></div>
                @if ($errors->has('same_person'))<div class="mt-2"><p class="error">{{ $errors->first('same_person') }}</p><x-form.checkbox name="same_person" :label="__('tailor_orders.form.same')" /></div>@endif</section>
        @endif

        <fieldset class="card mb-4"><legend class="float-left mb-1 w-full font-semibold">{{ __('tailor_orders.form.clothes') }}</legend>
            @error('lines')<p class="error clear-both">{{ $message }}</p>@enderror
            <div class="clear-both">@include('tailor_orders::partials.rows')</div></fieldset>

        <section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('tailor_orders.form.when') }}</h2>
            @include('tailor_orders::partials.when', ['order' => null])
            @if ($busy !== [])<p class="help">{{ __('tailor_orders.form.busy', ['list' => implode(' · ', $busy)]) }}</p>@endif</section>

        <section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('tailor_orders.form.money') }}</h2>
            <div class="grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('tailor_orders.fields.paid')" /><x-form.select name="account_id" :label="__('tailor_orders.fields.account_id')" :options="$accounts" :value="$cash" /></div>
            <p class="help">{{ __('tailor_orders.form.money_help') }}</p>
            @error('override_reason')<div class="mt-2"><x-form.text name="override_reason" :label="__('tailor_orders.fields.override_reason')" maxlength="200" /></div>@enderror</section>
        @include('tailor_sms::partials.tick', ['party' => $party])
        <p class="my-3 text-lg font-semibold" data-sum hidden></p>
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('tailor_orders.form.save') }}</button>
    </form>
    @endif
</x-layouts.panel>
