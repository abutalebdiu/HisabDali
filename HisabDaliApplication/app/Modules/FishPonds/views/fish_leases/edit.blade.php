{{-- M85.01 A lease changed: all of it while no money stands on it, else the note and the reminder. Added by hand (batch 47). Needs $lease, $free, $remind. --}}
@php $w = fn (string $k) => __('fish_leases.'.$k); @endphp
<x-layouts.panel :title="$w('do.edit')">
    <a href="{{ route('panel.fish_leases.show', $lease) }}" class="btn-link !px-0">← {{ $lease->pondNames() }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ $w('do.edit') }}</h1>
    <form method="POST" action="{{ route('panel.fish_leases.update', $lease) }}" class="max-w-2xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        @foreach (['form', 'ponds'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        @if ($free)@include('fish_ponds::fish_leases._terms', ['renew' => false, 'today' => $lease->from_on->toDateString()])
        @else<input type="hidden" name="only_note" value="1">
            <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('form.only_note') }}</p>
            <section class="card space-y-3"><x-form.number name="remind_days" :label="$w('fields.remind_days')" :value="$remind" :decimals="0" /><x-form.textarea name="note" :label="$w('fields.note')" :value="$lease->note" maxlength="500" /></section>@endif
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.fish_leases.show', $lease) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
