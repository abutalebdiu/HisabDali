{{-- M42.05 Used without a bill. Needs $items, $units, $rows, $services, $staff, $today, $formKey. Added by hand (batch 26). --}}
<x-layouts.panel :title="__('salon_supplies.new')">
    <a href="{{ route('panel.salon_supplies.index') }}" class="btn-link !px-0">← {{ __('salon_supplies.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('salon_supplies.new') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('salon_supplies.new_help') }} @allowed('core.inventory.stock.adjust')<a href="{{ route('panel.stock.move_create', ['kind' => 'damage']) }}" class="btn-link !px-0">{{ __('salon_supplies.broken') }}</a>@endallowed</p>
    @if ($items === [])<p class="card text-sm">{{ __('salon_supplies.no_items') }} @allowed('core.inventory.item.create')<a href="{{ route('panel.items.create') }}" class="btn-link">{{ __('salon_supplies.add_item') }}</a>@endallowed</p>
    @else
        <form method="POST" action="{{ route('panel.salon_supplies.store') }}" class="card max-w-3xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            @error('rows')<p class="error">{{ $message }}</p>@enderror
            @include('salon_supplies::partials.rows', ['have' => []])
            <div class="grid gap-4 sm:grid-cols-3"><x-form.date name="day" :label="__('salon_supplies.fields.day')" :value="$today" :max="$today" required /><x-form.select name="service_id" :label="__('salon_supplies.fields.service_id')" :options="$services" /><x-form.select name="staff_id" :label="__('salon_supplies.fields.staff_id')" :options="$staff" /></div>
            <x-form.text name="note" :label="__('salon_supplies.fields.note')" maxlength="200" />
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form>
    @endif
</x-layouts.panel>
