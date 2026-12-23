{{-- M40.02 One fill in a list. Needs $fill (asset, driver.party, party, voucher), $about (what is unusual, by fill), and optional $for (names of trips), $vehicleKnown. Added by hand (batch 25). --}}
@php use App\Modules\FuelLogs\Models\FuelFill; use App\Modules\FuelLogs\Support\FuelSettings; use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; $words = $about[(string) $fill->getKey()] ?? []; @endphp
<li class="py-2.5 text-sm">
    <a href="{{ route('panel.fuel_logs.show', $fill) }}" class="flex items-start justify-between gap-3">
        <span class="min-w-0"><span class="block font-medium hover:underline">@unless ($vehicleKnown ?? false){{ Vehicles::label($fill->asset) }} · @endunless{{ __('fuel_logs.kinds.'.$fill->kind) }} {{ FuelSettings::qty($fill->qty, $fill->kind) }}@unless ($fill->is_full) <span class="font-normal text-gray-500">({{ __('fuel_logs.part') }})</span>@endunless</span>
            <span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([Display::date($fill->filled_on), $fill->value !== null ? __('fuel_logs.km', ['km' => Display::quantity($fill->value)]) : null, $fill->driver?->displayName(), $fill->pump(), ($for ?? [])[(string) $fill->operation_id] ?? null])) }}</span></span>
        <span class="shrink-0 text-right"><span class="block font-semibold">{{ $fill->amount_paisa > 0 ? Money::show($fill->amount_paisa) : '—' }}</span><span class="block text-xs text-gray-500">{{ __('fuel_logs.paid_short.'.$fill->paid_by) }}</span></span>
    </a>
    @if (in_array($fill->paid_by, [FuelFill::ROAD, FuelFill::WRITTEN], true) && ! $fill->isInBooks())<p class="mt-1 text-xs text-amber-800">{{ __('fuel_logs.not_in_books') }}</p>@endif
    @foreach ($words as $w)<p class="mt-1 text-xs text-amber-800">{{ $w['words'] }}@if ($loop->last) <span class="font-medium">{{ __('fuel_logs.compare') }}</span>@endif</p>@endforeach
</li>
