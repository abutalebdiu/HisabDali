{{-- M51.02 The registration of the club and its bank account for money from abroad. Needs $paper (or null), $banks, $today. Added by hand (batch 31). --}}
@php $w = fn (string $k) => __('club_foreign.'.$k); $f = fn (string $k) => __('club_foreign.fields.'.$k); @endphp
<x-layouts.panel :title="$w('paper.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.club_gifts.foreign.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('paper.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ $w('paper.help') }}</p>
    <form method="POST" action="{{ route('panel.club_gifts.foreign.paper.save') }}" class="card max-w-2xl space-y-4" novalidate autocomplete="off">@csrf
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        <x-form.text name="number" :label="$f('reg_number')" :value="$paper?->number" maxlength="80" required />
        <div class="grid gap-4 sm:grid-cols-2"><x-form.date name="registered_on" :label="$f('registered_on')" :value="$paper?->registered_on->toDateString()" :max="$today" required /><x-form.date name="valid_until" :label="$f('valid_until')" :value="$paper?->valid_until->toDateString()" required /></div>
        @if ($banks === [])<p class="text-amber-800">{{ $w('paper.no_bank') }}</p>@else<x-form.select name="account_id" :label="$f('account_id')" :value="$paper?->account_id" :options="$banks" :help="$w('paper.bank_help')" required />@endif
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form>
</x-layouts.panel>
