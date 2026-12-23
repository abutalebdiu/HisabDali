{{-- M79.11 One paper: its words, giving it out, cancelling it. Needs $certificate, $texts, $today, $open. Added by hand (batch 26). --}}
@php
    use App\Support\Access\Access; use App\Support\Display;
    $manage = Access::allows('hr.leaving.manage'); $t = fn (string $key, array $fill = []) => __('staff_certificates.show.'.$key, $fill);
@endphp
<x-layouts.panel :title="Display::digits($certificate->number)">
    <a href="{{ route('panel.staff_certificates.index') }}" class="btn-link !px-0">← {{ __('staff_certificates.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('staff_certificates.kinds.'.$certificate->kind) }} {{ Display::digits($certificate->number) }}</h1><p class="text-sm text-gray-600">{{ $certificate->getAttribute('name') }} · {{ __('staff_certificates.states.'.$certificate->state) }}</p></div>
        <div class="flex flex-wrap gap-2"><a href="{{ route('panel.staff_certificates.print', $certificate) }}" class="btn-secondary">{{ $t('print') }}</a>@if ($manage && $certificate->isDraft())<a href="{{ route('panel.staff_certificates.edit', $certificate) }}" class="btn-secondary">{{ __('ui.edit') }}</a>@endif</div>
    </div>
    @foreach (['leaving', 'certificate', 'kind'] as $field) @error($field)<p class="card error mb-3 !mt-0 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($open)@include('staff_leaving::partials.open_dues')@endif
    <section class="card max-w-3xl" aria-labelledby="text-title"><h2 id="text-title" class="mb-2 text-sm text-gray-500">{{ $t('text') }}</h2>
        <div lang="{{ $certificate->language }}" class="space-y-2"><p class="font-semibold">{{ $texts['title'] }}</p>@foreach ($texts['paragraphs'] as $paragraph)<p>{{ $paragraph }}</p>@endforeach</div>
        <p class="mt-4 text-xs text-gray-500">{{ $t('by', ['name' => $certificate->maker?->name ?? '—']) }}@if ($certificate->given_on) · {{ $t('given_by', ['name' => $certificate->giver?->name ?? '—', 'day' => Display::date($certificate->given_on)]) }}@endif</p>
        @if ($certificate->cancelled_at)<p class="mt-1 text-sm text-rose-800">{{ $t('cancelled_by', ['name' => $certificate->canceller?->name ?? '—', 'day' => Display::date($certificate->cancelled_at->copy()->timezone('Asia/Dhaka')), 'reason' => $certificate->cancel_reason]) }}</p>@endif
    </section>
    @if ($manage && $certificate->isDraft())
        <section class="card mt-4 max-w-3xl" aria-labelledby="give-title"><h2 id="give-title" class="font-semibold">{{ $t('give') }}</h2><p class="help">{{ $t('give_help') }}</p>
            <form method="POST" action="{{ route('panel.staff_certificates.give', $certificate) }}" class="mt-3 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.date name="given_on" :label="__('staff_certificates.fields.given_on')" :value="$today" :max="$today" required /><button type="submit" class="btn-primary">{{ $t('give') }}</button></form></section>
    @endif
    @if ($manage && $certificate->state !== 'cancelled')
        <details class="card mt-4 max-w-3xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-semibold">{{ $t('cancel') }}</summary><p class="help">{{ $t('cancel_help') }}</p>
            <form method="POST" action="{{ route('panel.staff_certificates.cancel', $certificate) }}" class="mt-3 flex flex-wrap items-end gap-2" novalidate>@csrf<div class="min-w-[14rem] flex-1"><x-form.text name="reason" :label="__('staff_certificates.fields.reason')" maxlength="200" required /></div><button type="submit" class="btn-danger">{{ $t('cancel') }}</button></form></details>
    @endif
</x-layouts.panel>
