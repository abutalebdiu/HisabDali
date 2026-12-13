{{--
    M05.01 Edit the farm facts (farming_since, family_workers, usual_market,
    farm_note). Name and place are changed on the business profile by the
    owner (MSG-M05.01-03). Added by hand.
--}}
<x-layouts.panel :title="__('farm.edit')">
    <a href="{{ route('panel.farm.show') }}" class="btn-link !px-0">← {{ __('farm.back') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2">{{ __('farm.edit') }}</h1>
    <p class="text-sm text-gray-600">{{ __('farm.owner_edits_name') }}</p>

    <form method="POST" action="{{ route('panel.farm.update') }}" class="mt-4 grid gap-4 lg:grid-cols-3">
        @csrf @method('PUT')
        <section class="card lg:col-span-2">
            @if ($facts->isEmpty())
                <p class="text-sm text-gray-600">{{ __('farm.no_facts') }}</p>
            @else
                <x-form.custom-fields :definitions="$facts" :values="$values" name="facts" />
            @endif
        </section>
        <aside>
            <button type="submit" class="btn-primary w-full justify-center">{{ __('farm.save') }}</button>
        </aside>
    </form>
</x-layouts.panel>
