{{-- M85.01 A new lease, or ($renew) the next term of one. Added by hand (batch 47). Needs $lease, $renew, $today, $formKey, $remind, and when new $ponds, $chosen, $parties, $mayParty. --}}
@php use App\Modules\FishPonds\Support\Ponds; $w = fn (string $k) => __('fish_leases.'.$k); $ticked = $renew ? [] : array_map('strval', array_filter((array) old('ponds', $chosen), 'is_scalar')); @endphp
<x-layouts.panel :title="$w($renew ? 'renew.title' : 'new')">
    <a href="{{ $renew ? route('panel.fish_leases.show', $lease) : route('panel.fish_leases.index') }}" class="btn-link !px-0">← {{ $renew ? $lease->pondNames() : $w('title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $w($renew ? 'renew.title' : 'new') }}</h1>
    @if ($renew)<p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $w('renew.help') }}</p>@endif
    @if (! $renew && $ponds->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $w('form.no_ponds') }} <a href="{{ route('panel.fish_ponds.create') }}" class="underline">{{ __('fish_ponds.new') }}</a></p>
    @else
        <form method="POST" action="{{ $renew ? route('panel.fish_leases.renew', $lease) : route('panel.fish_leases.store') }}" class="max-w-2xl space-y-4" novalidate>
            @csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            @foreach (['form_key', 'form', 'ponds'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            @unless ($renew)
                <fieldset class="card space-y-3"><legend class="float-left mb-1 w-full font-semibold">{{ $w('form.which') }}</legend>
                    <div class="clear-both grid gap-2 sm:grid-cols-2">@foreach ($ponds as $u)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2.5"><input type="checkbox" name="ponds[]" value="{{ $u->getKey() }}" class="h-5 w-5" @checked(in_array((string) $u->getKey(), $ticked, true) || ($ponds->count() === 1 && $ticked === []))> <span>{{ Ponds::name($u) }}@if (Ponds::size($u))<span class="block text-xs text-gray-600">{{ Ponds::size($u) }}</span>@endif</span></label>@endforeach</div>
                    @if ($ponds->count() > 1)<p class="help">{{ $w('form.share') }}</p>@endif
                    <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="party_id" :label="$w('fields.party_id')" :options="$parties" />@if ($mayParty)<x-form.text name="party_name" :label="$w('fields.party_name')" maxlength="100" />@endif</div>
                </fieldset>
            @endunless
            @include('fish_ponds::fish_leases._terms')
            <button type="submit" class="btn-primary w-full justify-center py-3 text-base sm:w-auto">{{ $renew ? $w('renew.button') : __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
