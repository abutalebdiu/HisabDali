{{-- M77.04 An item of the centre becomes a reagent. Needs $diagReagent, $items. Added by hand (batch 45). --}}
<x-layouts.panel :title="__('diag_reagents.adopt')">
    <a href="{{ route('panel.diag_reagents.index') }}" class="btn-link !px-0">← {{ __('diag_reagents.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('diag_reagents.adopt') }}</h1>
    @if ($items === [])<p class="card max-w-2xl text-gray-600">{{ __('diag_reagents.adopt_none') }}</p>
    @else<form method="POST" action="{{ route('panel.diag_reagents.adopt.store') }}" class="card max-w-3xl space-y-4" novalidate>@csrf<x-form.select name="item_id" :label="__('diag_reagents.fields.item_id')" :options="$items" required />@include('diag_reagents::diag_reagents._form')<button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form>@endif
</x-layouts.panel>
