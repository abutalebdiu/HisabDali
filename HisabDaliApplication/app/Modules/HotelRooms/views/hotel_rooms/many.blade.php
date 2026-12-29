{{-- M69.01 Several rooms at one press, from a number to a number. Needs $types. Added by hand (batch 41). --}}
<x-layouts.panel :title="__('hotel_rooms.many.title')">
    <h1 class="mb-1 text-xl font-semibold">{{ __('hotel_rooms.many.title') }}</h1><p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('hotel_rooms.many.help') }}</p>
    <form method="POST" action="{{ route('panel.hotel_rooms.many.store') }}" class="card max-w-2xl" novalidate>@csrf
        <div class="grid grid-cols-2 gap-4"><x-form.text name="from" :label="__('hotel_rooms.fields.from')" maxlength="20" required /><x-form.text name="to" :label="__('hotel_rooms.fields.to')" maxlength="20" required />
            <x-form.select name="type_id" :label="__('hotel_rooms.fields.type_id')" :options="$types" required /><x-form.text name="floor" :label="__('hotel_rooms.fields.floor')" maxlength="40" /></div>
        <div class="mt-6 flex gap-2"><button type="submit" class="btn-primary">{{ __('hotel_rooms.many.save') }}</button><a href="{{ route('panel.hotel_rooms.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
