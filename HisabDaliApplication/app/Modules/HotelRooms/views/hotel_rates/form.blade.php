{{-- M69.01 A price of certain days: new (for several kinds of room) or changed (one). Needs $rate, $types (empty for one that is there). Added by hand (batch 41). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Operations\Support\ScheduleRules; $days = array_combine(ScheduleRules::WEEKDAYS, array_map(fn ($d) => __('hotel_rates.weekdays.'.$d), ScheduleRules::WEEKDAYS)); $title = $rate->exists ? __('ui.edit_item', ['item' => __('hotel_rates.singular')]) : __('hotel_rates.new'); @endphp
<x-layouts.panel :title="$title">
    <h1 class="mb-1 text-xl font-semibold">{{ $title }}</h1><p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $rate->exists ? $rate->type?->name : __('hotel_rates.help') }}</p>
    <form method="POST" action="{{ $rate->exists ? route('panel.hotel_rates.update', $rate) : route('panel.hotel_rates.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf @if ($rate->exists)@method('PUT')@endif
        <x-form.text name="name" :label="__('hotel_rates.fields.name')" :value="$rate->name" maxlength="80" :placeholder="__('hotel_rates.name_hint')" required />
        <div class="grid gap-4 sm:grid-cols-2"><x-form.date name="from_on" :label="__('hotel_rates.fields.from_on')" :value="$rate->from_on?->toDateString()" /><x-form.date name="to_on" :label="__('hotel_rates.fields.to_on')" :value="$rate->to_on?->toDateString()" /></div>
        <x-form.checkboxes name="weekdays" :label="__('hotel_rates.fields.weekdays')" :options="$days" :value="$rate->weekdays ?? []" :help="__('hotel_rates.weekdays_help')" />
        @if ($rate->exists)<x-form.number name="price" :label="__('hotel_rates.fields.price')" :value="Money::toTaka($rate->price_paisa)" required />
        @else<fieldset><legend class="label">{{ __('hotel_rates.fields.price') }}</legend>@error('prices')<p class="error" role="alert">{{ $message }}</p>@enderror<div class="grid gap-3 sm:grid-cols-2">@foreach ($types as $type)<x-form.number :name="'prices['.$type->id.']'" :label="$type->name" :help="$type->price_paisa === null ? null : __('hotel_rates.usual', ['sum' => Money::show($type->price_paisa)])" />@endforeach</div><p class="help">{{ __('hotel_rates.prices_help') }}</p></fieldset>@endif
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.hotel_rates.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
    @if ($rate->exists)<form method="POST" action="{{ route('panel.hotel_rates.destroy', $rate) }}" class="mt-4">@csrf @method('DELETE')<button type="submit" class="btn-danger">{{ __('ui.delete') }}</button></form>@endif
</x-layouts.panel>
