{{-- M60.02 Name, number and note of a batch; its days are moved on the farmer's page. Needs $batch. Added by hand (batch 36). --}}
<x-layouts.panel :title="$batch->name">
    <a href="{{ route('panel.farmer_credits.show', $batch->farm->party_id) }}" class="btn-link !px-0">← {{ $batch->farm->party->name }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('farmer_credits.batch.change') }}</h1>
    <form method="POST" action="{{ route('panel.farmer_credits.batches.update', $batch) }}" class="card max-w-2xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        <x-form.text name="name" :label="__('farmer_credits.batch.fields.name')" :value="$batch->name" maxlength="100" required />
        <x-form.number name="heads" :label="__('farmer_credits.batch.fields.heads')" :value="$batch->heads" />
        <x-form.textarea name="note" :label="__('farmer_credits.batch.fields.note')" :value="$batch->note" maxlength="500" />
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
