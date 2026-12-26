{{-- M59.01 Lots of animals: details. Generated with hisab:crud, changed by hand (batch 36). --}}
<x-layouts.panel :title="__('fat_lots.singular')">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h1 class="text-xl font-semibold">{{ __('fat_lots.singular') }}</h1>
        <div class="flex gap-2">
            @allowed('agri.livestock.unit.manage')
            <a href="{{ route('panel.fat_lots.edit', $fatLot) }}" class="btn-primary">{{ __('ui.edit') }}</a>
            @endallowed
            <a href="{{ route('panel.fat_lots.index') }}" class="btn-secondary">{{ __('ui.back_to_list') }}</a>
        </div>
    </div>

    <dl class="card grid gap-x-6 gap-y-3 sm:grid-cols-[12rem_1fr]">
        <dt class="font-medium text-gray-600">{{ __('fat_lots.fields.name') }}</dt>
        <dd>{{ $fatLot->name }}</dd>
        <dt class="font-medium text-gray-600">{{ __('fat_lots.fields.starts_on') }}</dt>
        <dd>{{ \App\Support\Display::date($fatLot->starts_on) }}</dd>
        <dt class="font-medium text-gray-600">{{ __('fat_lots.fields.sell_on') }}</dt>
        <dd>{{ \App\Support\Display::date($fatLot->sell_on) }}</dd>
        <dt class="font-medium text-gray-600">{{ __('fat_lots.animals') }}</dt>
        <dd><a class="underline" href="{{ route('panel.fat_cattle.index', ['lot' => $fatLot->id]) }}">{{ \App\Support\Display::number($fatLot->animals_count) }}</a></dd>
        <dt class="font-medium text-gray-600">{{ __('fat_lots.fields.note') }}</dt>
        <dd>{{ $fatLot->note }}</dd>
    </dl>
</x-layouts.panel>
