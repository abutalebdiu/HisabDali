{{-- M43.04 A new trip: fetch or bring. Needs what LaundryTripController::create gives. Added by hand (batch 27). --}}
<x-layouts.panel :title="__('laundry_trips.new.'.$kind)">
    <a href="{{ route('panel.laundry_trips.index') }}" class="btn-link !px-0">← {{ __('laundry_trips.back') }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('laundry_trips.new.'.$kind) }}</h1>
    @if ($kind === 'fetch' && $party === null)
        <form method="GET" action="{{ route('panel.laundry_trips.create') }}" class="card mb-4 max-w-2xl" role="search">
            <input type="hidden" name="kind" value="fetch"><label for="find_q" class="label">{{ __('laundry_trips.form.find') }}</label>
            <div class="flex gap-2"><input type="search" id="find_q" name="q" value="{{ $q }}" class="input" maxlength="60"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></div>
            @if ($found !== null)<ul class="mt-2 space-y-1 text-sm">@forelse ($found as $id => $label)<li><a href="{{ route('panel.laundry_trips.create', ['kind' => 'fetch', 'party' => $id]) }}" class="btn-link !px-0">{{ $label }}</a></li>@empty<li class="text-gray-600">{{ __('laundry_trips.form.not_found') }}</li>@endforelse</ul>@endif
        </form>
    @endif
    <form method="POST" action="{{ route('panel.laundry_trips.store') }}" class="max-w-2xl" novalidate>
        @csrf<input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="key" value="{{ $key }}">
        <section class="card mb-4 space-y-3">
            @if ($kind === 'bring')
                @if ($orders === [])<p class="text-gray-700">{{ __('laundry_trips.form.no_orders') }}</p>
                @else<x-form.select name="order_id" :label="__('laundry_trips.fields.order_id')" :options="$orders" :value="$order?->getKey()" required />@endif
                @if ($order !== null && $order->mobile === null)<x-form.mobile name="mobile" :label="__('laundry_trips.fields.mobile')" />@endif
            @elseif ($party !== null)
                <p>{{ __('laundry_trips.form.customer', ['name' => $party->name]) }} <a href="{{ route('panel.laundry_trips.create', ['kind' => 'fetch']) }}" class="btn-link">{{ __('laundry_trips.form.other') }}</a></p><input type="hidden" name="party_id" value="{{ $party->getKey() }}">
                @if (blank($party->mobile))<x-form.mobile name="mobile" :label="__('laundry_trips.fields.mobile')" required />@endif
            @else
                <div class="grid gap-3 sm:grid-cols-2"><x-form.mobile name="mobile" :label="__('laundry_trips.fields.mobile')" :help="__('laundry_trips.form.mobile_help')" required /><x-form.text name="name" :label="__('laundry_trips.fields.name')" maxlength="100" /></div>
            @endif
        </section>
        @if ($kind === 'fetch' || $orders !== [])
            @include('laundry_trips::partials.form')
            <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('laundry_trips.form.save') }}</button>
        @endif
    </form>
</x-layouts.panel>
