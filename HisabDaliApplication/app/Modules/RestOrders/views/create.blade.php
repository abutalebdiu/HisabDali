{{-- M82.02 A new order at a table, a parcel or a delivery (/panel/rest_orders/create?kind=&table=). Needs $kind, $table, $tables, $sizes, $waiters, $customers, $mine, $key. Added by hand (batch 46). --}}
@php
    use App\Support\Access\Access;
    $title = $kind === 'table' && $table ? $table->title() : __('rest_orders.form.new.'.$kind); $who = $errors->hasAny(['party_id', 'customer_name', 'customer_mobile', 'note']) || filled(old('customer_name'));
    $bill = $kind !== 'table' && Route::has('panel.rest_bills.quick') && Access::allows('service.restaurant.bill.record');
@endphp
<x-layouts.panel :title="$title">
    <a href="{{ route('panel.rest_orders.index') }}" class="btn-link !px-0">← {{ __('rest_orders.title') }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @if ($sizes->isEmpty())<p class="card max-w-2xl">{{ __('rest_orders.form.no_menu') }} @if (Access::allows('service.restaurant.menu.manage') && Route::has('panel.rest_menu.index'))<a href="{{ route('panel.rest_menu.index') }}" class="btn-link">{{ __('rest_orders.form.to_menu') }}</a>@endif</p>
    @else
    <form method="POST" action="{{ route('panel.rest_orders.store') }}" class="max-w-2xl" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="kind" value="{{ $kind }}">
        @error('kind')<p class="error">{{ $message }}</p>@enderror
        <div class="mb-3 grid grid-cols-2 gap-3">
            @if ($kind === 'table')
                @if ($table)<input type="hidden" name="table_id" value="{{ $table->id }}">@error('table_id')<p class="error col-span-2">{{ $message }}</p>@enderror
                @else<div class="col-span-2"><x-form.select name="table_id" :label="__('rest_orders.fields.table_id')" :options="$tables->mapWithKeys(fn ($t) => [$t->id => $t->title().($t->place ? ' ('.$t->place.')' : '')])->all()" required /></div>@endif
            @endif
            @if ($waiters !== [])<x-form.select name="waiter_id" :label="__('rest_orders.fields.waiter_id')" :options="$waiters" :value="$mine" />@endif
            @if ($kind === 'table')<x-form.number name="guests" :label="__('rest_orders.fields.guests')" :decimals="0" maxlength="3" />@endif
        </div>
        <details class="card mb-3" @if ($kind === 'delivery' || $who) open @endif><summary class="cursor-pointer font-medium">{{ __('rest_orders.form.who') }}</summary><div class="mt-3">@include('rest_orders::partials.who', ['order' => null])</div></details>
        @if ($bill)@include('rest_bills::partials.quick')@endif
        @component('rest_orders::partials.menu', ['sizes' => $sizes])
            @slot('buttons')
                <button type="submit" name="send" value="1" class="btn-primary flex-1 !py-3 text-base">{{ __('rest_orders.form.send') }}</button>
                @if ($bill)<button type="submit" formaction="{{ route('panel.rest_bills.quick') }}" class="btn-secondary flex-1 !py-3">{{ __('rest_orders.form.send_bill') }}</button>@endif
                <button type="submit" class="btn-secondary flex-1 !py-3">{{ __('rest_orders.form.keep') }}</button>
            @endslot
        @endcomponent
    </form>
    @endif
</x-layouts.panel>
