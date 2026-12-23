{{-- M79.11 A draft of a paper is changed. Needs $certificate. Added by hand (batch 26). --}}
<x-layouts.panel :title="__('staff_certificates.edit')">
    <a href="{{ route('panel.staff_certificates.show', $certificate) }}" class="btn-link !px-0">← {{ \App\Support\Display::digits($certificate->number) }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('staff_certificates.edit') }}</h1>
    @error('leaving')<p class="card error mb-3 !mt-0 max-w-3xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.staff_certificates.update', $certificate) }}" class="card max-w-3xl" novalidate>@csrf @method('PUT')
        @include('staff_leaving::certificates._form', ['kind' => $certificate->kind, 'values' => ['from_day' => $certificate->from_day->toDateString(), 'to_day' => $certificate->to_day?->toDateString()] + $certificate->only(['language', 'name', 'post', 'work', 'conduct', 'signer_name', 'signer_post'])])
        <button type="submit" class="btn-primary mt-6">{{ __('ui.save') }}</button></form>
</x-layouts.panel>
