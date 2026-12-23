{{-- M39.01 One rental in a list. Needs $rental and $money (RentalMoney::of). Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Rentals\Support\RentalWords; use App\Support\Display; @endphp
<li>
    <a href="{{ route('panel.rentals.show', $rental) }}" class="flex items-start justify-between gap-3 px-3 py-3 hover:bg-gray-50 sm:px-4">
        <span class="min-w-0">
            <span class="block font-medium">{{ RentalWords::vehicle($rental) }}</span>
            <span class="block text-sm text-gray-700">{{ $rental->party?->name }}</span>
            <span class="block text-xs text-gray-600">{{ RentalWords::span($rental->from_at, $rental->to_at) }}</span>
            <span class="block text-xs text-gray-500">{{ Display::digits($rental->code()) }}</span>
        </span>
        <span class="flex shrink-0 flex-col items-end gap-1 text-right text-sm">
            @include('rentals::partials.state', ['rental' => $rental])
            <span class="font-semibold">{{ Money::show($money['bill']) }}</span>
            @if ($rental->state === 'cancelled')@if ($money['owed'] < 0)<span class="text-xs text-rose-700">{{ __('rentals.to_give_back', ['amount' => Money::show($money['owed'])]) }}</span>@endif
            @elseif ($money['due'] > 0)<span class="text-xs text-rose-700">{{ __('rentals.still_due', ['amount' => Money::show($money['due'])]) }}</span>
            @elseif ($money['due'] < 0)<span class="text-xs text-rose-700">{{ __('rentals.to_give_back', ['amount' => Money::show($money['due'])]) }}</span>@endif
            @if ($money['deposit'] > 0)<span class="text-xs text-sky-700">{{ __('rentals.deposit_held', ['amount' => Money::show($money['deposit'])]) }}</span>@endif
        </span>
    </a>
</li>
