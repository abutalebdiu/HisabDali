{{-- M43.04 Another day, person, address or charge. Needs what LaundryTripController::edit gives. Added by hand (batch 27). --}}
<x-layouts.panel :title="$trip->number()">
    <a href="{{ route('panel.laundry_trips.show', $trip) }}" class="btn-link !px-0">← {{ $trip->number() }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('laundry_trips.kinds.'.$trip->kind) }}: {{ $trip->name() }}</h1>
    <form method="POST" action="{{ route('panel.laundry_trips.update', $trip) }}" class="max-w-2xl" novalidate>
        @csrf @method('PUT')
        @if ($trip->order_id === null)
            <section class="card mb-4"><div class="grid gap-3 sm:grid-cols-2"><x-form.mobile name="mobile" :label="__('laundry_trips.fields.mobile')" :value="$trip->mobile" required /><x-form.text name="name" :label="__('laundry_trips.fields.name')" :value="$trip->customer_name" maxlength="100" /></div></section>
        @endif
        @include('laundry_trips::partials.form')
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
