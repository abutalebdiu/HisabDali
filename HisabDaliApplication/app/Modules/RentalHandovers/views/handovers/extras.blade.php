{{-- M39.02 What the customer may have to pay more, line by line; a line left empty is not charged (/panel/rentals/{rental}/extras). Needs $rental, $out, $back, $lines, $other, $saved, $tank. Added by hand (batch 24). --}}
@php
    use App\Modules\DailyDeposits\Controllers\DailyDepositController; use App\Modules\Ledger\Support\Money; use App\Modules\RentalHandovers\Support\Extras; use App\Modules\RentalHandovers\Support\Handovers; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display;
    $sum = fn (array $line) => $saved === null ? $line['amount_paisa'] : ($saved[$line['key']]['paisa'] ?? null);
    $box = fn (?int $paisa) => $paisa === null ? '' : Display::number(DailyDepositController::short($paisa));
@endphp
<x-layouts.panel :title="__('rental_handovers.extras.title')">
    <a href="{{ route('panel.rentals.show', $rental) }}" class="btn-link !px-0">← {{ Display::digits((string) $rental->operation->code) }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('rental_handovers.extras.title') }}: {{ Vehicles::label($rental->asset) }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $rental->party->name }}</p>
    @include('rental_handovers::partials.problems')
    @error('handover')<div class="alert-error" role="alert">{{ $message }}</div>@enderror

    <div class="max-w-3xl space-y-4">
        <form method="POST" action="{{ route('panel.rental_handovers.extras.store', $rental) }}" class="card space-y-4" novalidate>
            @csrf
            <p class="text-sm text-gray-600">{{ __($lines === [] ? 'rental_handovers.extras.nothing' : 'rental_handovers.extras.intro') }}</p>
            @foreach ([...$lines, $other] as $line)
                @php $key = $line['key']; $typed = in_array($key, Extras::TYPED, true); @endphp
                <div class="grid gap-2 border-t border-gray-100 pt-3 sm:grid-cols-[1fr_10rem] sm:items-start">
                    <div>
                        @if ($key === 'other')<p class="text-sm font-medium">{{ __('rental_handovers.extras.other') }}</p>@else<p class="text-sm font-medium">{{ __('rentals.kinds.'.$line['kind']) }}: {{ $line['label'] }}</p>@endif
                        @if ($line['rate_paisa'] !== null && $line['quantity'] !== null)<p class="text-xs text-gray-600">{{ Display::quantity($line['quantity']) }} × {{ Money::show($line['rate_paisa']) }}</p>@endif
                        @if ($line['note'])<p class="text-xs text-gray-600">{{ $line['note'] }}</p>@endif
                        @if ($line['amount_paisa'] === null && $key !== 'other')<p class="text-xs text-amber-900">{{ __('rental_handovers.extras.no_price') }}</p>@endif
                        @if ($typed)<input type="text" name="labels[{{ $key }}]" value="{{ old('labels.'.$key, $saved[$key]['label'] ?? '') }}" maxlength="120" placeholder="{{ __('rental_handovers.extras.for_example') }}" aria-label="{{ __('rental_handovers.extras.for') }}" class="input mt-1">@error('labels.'.$key)<p class="error">{{ $message }}</p>@enderror @endif
                    </div>
                    <div>
                        <label for="amount_{{ $key }}" class="label">{{ __('rental_handovers.extras.amount') }}</label>
                        <input type="text" id="amount_{{ $key }}" name="amounts[{{ $key }}]" value="{{ old('amounts.'.$key, $box($sum($line))) }}" inputmode="decimal" autocomplete="off" @class(['input', 'input-error' => $errors->has('amounts.'.$key)])>
                        @error('amounts.'.$key)<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
            @endforeach
            <button type="submit" class="btn-primary w-full justify-center !py-3 !text-base sm:w-auto">{{ __('rental_handovers.extras.save') }}</button>
        </form>
        @include('rental_handovers::partials.compare', ['sides' => ['out' => $out, 'back' => $back], 'ran' => Handovers::ran($out, $back), 'late' => Extras::lateMinutes($rental, $back)])
    </div>
</x-layouts.panel>
