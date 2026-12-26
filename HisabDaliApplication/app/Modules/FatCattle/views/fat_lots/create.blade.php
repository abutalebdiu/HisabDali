{{-- M59.01 Lots of animals: add. Generated with hisab:crud, changed by hand (batch 36). --}}
<x-layouts.panel :title="__('ui.add_new', ['item' => __('fat_lots.singular')])">
    <h1 class="text-xl font-semibold mb-4">{{ __('ui.add_new', ['item' => __('fat_lots.singular')]) }}</h1>

    <form method="POST" action="{{ route('panel.fat_lots.store') }}" class="card" novalidate>
        @csrf
        @include('fat_cattle::fat_lots._form', ['fatLot' => $fatLot])

        <div class="flex gap-2 mt-6">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.fat_lots.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
