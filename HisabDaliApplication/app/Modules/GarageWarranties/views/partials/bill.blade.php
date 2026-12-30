{{-- M84.05 On the bill of a job (GarageBills): the warranty, for the whole job and by line. Only fields, inside the form of the bill. Needs $job. Nothing is proposed but the owner's usual ones. Added by hand (batch 47). --}}
@php
    $warranty = \App\Modules\GarageWarranties\Support\Cover::form($job); $covers = __('garage_warranties.covers');
    $wrong = collect($errors->keys())->contains(fn ($k) => str_starts_with($k, 'warranty.') && ! str_starts_with($k, 'warranty.all.'));
    $opened = $wrong || $warranty['open'] || collect((array) old('warranty'))->except('all')->contains(fn ($r) => is_array($r) && (filled($r['days'] ?? null) || filled($r['km'] ?? null)));
@endphp
<section class="card" aria-labelledby="warranty-title">
    <h2 id="warranty-title" class="font-semibold">{{ __('garage_warranties.bill.title') }}</h2>
    <p class="help">{{ __('garage_warranties.bill.help') }}@if ($job->km === null) {{ __('garage_warranties.bill.no_km') }}@endif</p>
    <p class="mt-2 text-sm font-medium">{{ __('garage_warranties.bill.all') }}</p>
    @include('garage_warranties::partials.fields', ['key' => 'all', 'row' => $warranty['all']])
    @if ($warranty['lines'] !== [])
        <details class="mt-3" @if ($opened) open @endif><summary class="cursor-pointer py-1 text-sm text-emerald-800">{{ __('garage_warranties.bill.lines') }}</summary>
            @if ($warranty['open'])<p class="help">{{ __('garage_warranties.bill.usual') }}</p>@endif
            @foreach ($warranty['lines'] as $row)
                <div class="border-b border-gray-100 py-3 last:border-0"><p class="text-sm font-medium">{{ $row['name'] }}</p>@include('garage_warranties::partials.fields', ['key' => $row['id'], 'row' => $row])</div>
            @endforeach
        </details>
    @endif
</section>
