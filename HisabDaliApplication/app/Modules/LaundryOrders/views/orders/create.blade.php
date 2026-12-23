{{--
    M43.01 Clothes come in (/panel/laundry_orders/create?party=…&q=…&like=…&trip=…):
    the customer first (a page of its own load, so older orders are known),
    then the clothes, the day, money on wish. "Show the total" writes
    nothing. Works without the script. Needs OrderForm::data(), $party,
    $words, $found, $key, $look, $name, $mobile, $tripId, $before, $accounts,
    $cash. Added by hand (batch 27).
--}}
@php use App\Modules\LaundryPrices\Support\LaundrySettings; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display; $keep = array_filter(['trip' => $tripId]); @endphp
<x-layouts.panel :title="__('laundry_orders.new')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.laundry_orders.index') }}" class="btn-link !px-0">← {{ __('laundry_orders.title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('laundry_orders.new') }}</h1>

    @if ($groups === [])
        <p class="card mb-4 max-w-3xl">{{ __('laundry_orders.no_prices') }}@if (Access::allows('service.laundry.price.view')) <a href="{{ route('panel.laundry_prices.index') }}" class="btn-link">{{ __('laundry_orders.to_prices') }}</a>@endif</p>
    @else
    @if ($look)@include('laundry_orders::partials.look')@endif

    <section class="card mb-4 max-w-3xl">
        <h2 class="mb-2 font-semibold">{{ __('laundry_orders.customer.title') }}</h2>
        @if ($party)
            <p class="font-medium">{{ $party->name }} <a href="{{ route('panel.laundry_orders.create', $keep) }}" class="ml-2 text-sm font-normal underline">{{ __('laundry_orders.customer.other') }}</a></p>
            @if ($before->isNotEmpty())
                <ul class="mt-2 space-y-1 text-sm">@foreach ($before as $old)<li><a href="{{ route('panel.laundry_orders.create', $keep + ['like' => $old->getKey()]) }}" class="inline-block rounded-lg border border-gray-200 px-3 py-2 hover:bg-gray-50"><span class="font-medium">{{ __('laundry_orders.customer.again') }}</span> ({{ Display::date($old->taken_on) }}): {{ $old->lines->map(fn ($l) => $l->label().' × '.$l->qtyText())->implode('; ') }}</a></li>@endforeach</ul>
                <p class="help">{{ __('laundry_orders.customer.again_help') }}</p>
            @endif
        @else
            <form method="GET" action="{{ route('panel.laundry_orders.create') }}" class="flex items-end gap-2" role="search">
                @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <div class="min-w-0 flex-1"><label for="find_q" class="label">{{ __('laundry_orders.customer.find') }}</label><input type="search" id="find_q" name="q" value="{{ $words }}" maxlength="60" class="input"></div>
                <button type="submit" class="btn-secondary">{{ __('laundry_orders.customer.search') }}</button>
            </form>
            @if ($found === [])<p class="mt-2 text-sm text-gray-600">{{ __('laundry_orders.customer.nobody') }}</p>
            @elseif ($found)<ul class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-200">@foreach ($found as $id => $label)<li><a href="{{ route('panel.laundry_orders.create', $keep + ['party' => $id]) }}" class="block px-3 py-3 hover:bg-gray-50">{{ $label }}</a></li>@endforeach</ul>@endif
        @endif
    </section>

    <form method="POST" action="{{ route('panel.laundry_orders.store') }}" class="max-w-3xl" enctype="multipart/form-data" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ $key }}">
        @if ($tripId)<input type="hidden" name="trip_id" value="{{ $tripId }}">@endif
        @if ($party)<input type="hidden" name="party_id" value="{{ $party->getKey() }}">@error('name')<p class="error mb-2">{{ $message }}</p>@enderror
        @else
            <section class="card mb-4"><div class="grid gap-3 sm:grid-cols-2"><x-form.text name="name" :label="__('laundry_orders.fields.name')" :value="$name" maxlength="100" required /><x-form.mobile name="mobile" :label="__('laundry_orders.fields.mobile')" :value="$mobile" /></div>
                @if ($errors->has('same_person') || old('same_person'))<div class="mt-2">@error('same_person')<p class="error">{{ $message }}</p>@enderror<x-form.checkbox name="same_person" :label="__('laundry_orders.form.same_yes')" /></div>@endif
                <p class="help">{{ __('laundry_orders.customer.help') }}</p></section>
        @endif

        <fieldset class="card mb-4"><legend class="float-left mb-1 w-full font-semibold">{{ __('laundry_orders.form.clothes') }}</legend>
            <p class="help clear-both">{{ __('laundry_orders.form.clothes_help') }}</p>
            @error('lines')<p class="error">{{ $message }}</p>@enderror
            @include('laundry_orders::partials.rows', ['from' => 0])
        </fieldset>

        @include('laundry_orders::partials.when', ['order' => null])
        @include('laundry_sms::partials.tick')

        <details class="card mb-4" @if ($errors->has('photos') || $errors->has('photos.*')) open @endif><summary class="cursor-pointer font-semibold">{{ __('laundry_orders.form.photos') }}</summary>
            <input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" class="mt-3 block w-full text-sm" aria-label="{{ __('laundry_orders.form.photos') }}">
            <p class="help">{{ __('laundry_orders.form.photos_help', ['n' => Display::number(LaundrySettings::get('photos')), 'm' => Display::number(LaundrySettings::of(CurrentBusiness::get())['photo_months'])]) }}</p>
            @error('photos')<p class="error">{{ $message }}</p>@enderror @error('photos.*')<p class="error">{{ $message }}</p>@enderror
        </details>

        @if ($accounts !== [])
            <details class="card mb-4" @if (filled(old('paid')) || old('bill_now') || $errors->has('paid')) open @endif><summary class="cursor-pointer font-semibold">{{ __('laundry_orders.form.money') }}</summary>
                <div class="mt-3 grid grid-cols-2 gap-3"><x-form.select name="account_id" :label="__('laundry_orders.form.account')" :options="$accounts" :value="$cash" /><x-form.number name="paid" :label="__('laundry_orders.form.paid')" /></div>
                <p class="help">{{ __('laundry_orders.form.money_help') }}</p>
                <div class="mt-3"><x-form.checkbox name="bill_now" :label="__('laundry_orders.form.bill_now')" /></div>
                <p class="help">{{ __('laundry_orders.form.bill_now_help') }}</p>
            </details>
        @endif

        <div class="flex flex-wrap gap-2">
            <button type="submit" name="look" value="1" class="btn-secondary flex-1 !py-3 sm:flex-none">{{ __('laundry_orders.form.look') }}</button>
            <button type="submit" class="btn-primary flex-1 !py-3 sm:flex-none">{{ __('laundry_orders.form.save') }}</button>
        </div>
    </form>
    @endif
</x-layouts.panel>
