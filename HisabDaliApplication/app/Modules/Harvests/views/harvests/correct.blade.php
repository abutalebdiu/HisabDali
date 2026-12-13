{{-- M08.01 "ঠিক করুন": a new entry with the right figures; the old one is reversed with the reason (MSG-M08.01-08). Written by hand (batch 3). --}}
<x-layouts.panel :title="__('harvests.correct_title', ['number' => $harvest->number])">
    <a href="{{ route('panel.harvests.show', $harvest) }}" class="btn-link !px-0">← {{ $harvest->number }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1">{{ __('harvests.correct_title', ['number' => $harvest->number]) }}</h1>
    <p class="text-sm text-gray-600 mb-4">{{ __('harvests.correct_intro') }}</p>

    <form method="POST" action="{{ route('panel.harvests.correct_store', $harvest) }}" class="space-y-4 max-w-3xl" novalidate>
        @csrf
        @include('harvests::harvests._form')

        <div class="card">
            <x-form.textarea name="reason" :label="__('harvests.actions.reason')" :value="old('reason')" maxlength="250" required />
        </div>

        <div class="flex gap-2">
            <button type="submit" class="btn-primary">{{ __('harvests.actions.correct') }}</button>
            <a href="{{ route('panel.harvests.show', $harvest) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
