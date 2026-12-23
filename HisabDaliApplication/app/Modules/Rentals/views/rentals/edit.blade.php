{{-- M39.01 A booking changed before the vehicle went out. Needs $rental, $vehicles, $drivers, $settings. Added by hand (batch 24). --}}
@php use App\Modules\Rentals\Support\RentalWords; use App\Support\Display; @endphp
<x-layouts.panel :title="__('rentals.edit')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('rentals.edit') }}: {{ Display::digits($rental->code()) }}</h1>
    <form method="POST" action="{{ route('panel.rentals.update', $rental) }}" class="max-w-3xl space-y-4" novalidate>
        @csrf @method('PUT')
        @foreach (['rental', 'status'] as $field) @error($field)<p class="alert-error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card grid gap-3 sm:grid-cols-3">
            <x-form.select name="asset_id" :label="__('rentals.fields.asset_id')" :options="$vehicles" :value="$rental->asset_id" required />
            <x-form.text type="datetime-local" name="from_at" :label="__('rentals.fields.from_at')" :value="RentalWords::box($rental->from_at)" required />
            <x-form.text type="datetime-local" name="to_at" :label="__('rentals.fields.to_at')" :value="RentalWords::box($rental->to_at)" required />
        </section>
        @include('rentals::rentals._form', ['rental' => $rental])
        <div class="flex flex-wrap gap-3"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.rentals.show', $rental) }}" class="btn-secondary">{{ __('rentals.back') }}</a></div>
    </form>
</x-layouts.panel>
