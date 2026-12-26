{{-- M59.01 Lots of animals: edit and delete. Generated with hisab:crud, changed by hand (batch 36). --}}
<x-layouts.panel :title="__('ui.edit_item', ['item' => __('fat_lots.singular')])">
    <h1 class="text-xl font-semibold mb-4">{{ __('ui.edit_item', ['item' => __('fat_lots.singular')]) }}</h1>

    <form method="POST" action="{{ route('panel.fat_lots.update', $fatLot) }}" class="card" novalidate>
        @csrf
        @method('PUT')
        @include('fat_cattle::fat_lots._form', ['fatLot' => $fatLot])

        <div class="flex gap-2 mt-6">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.fat_lots.show', $fatLot) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>

    @allowed('agri.livestock.unit.manage')
    <form method="POST" action="{{ route('panel.fat_lots.destroy', $fatLot) }}" class="mt-4"
          onsubmit="return confirm(@js(__('ui.confirm_delete', ['item' => __('fat_lots.singular')])))">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn-danger">{{ __('ui.delete') }}</button>
    </form>
    @endallowed
</x-layouts.panel>
