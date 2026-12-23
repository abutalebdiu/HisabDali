{{-- M39.04 Fares of a bus, by counter or round. Part of trips.show and with its variables. Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Str; $fares = $entries[''] ?? collect(); @endphp
<section class="card mb-4 scroll-mt-4" id="fares" aria-labelledby="fares-title">
    <h2 id="fares-title" class="mb-2 font-semibold">{{ __('trips.parts.fares') }}</h2>
    @if ($fares->isEmpty())<p class="text-sm text-gray-600">{{ __($trip->state === 'planned' ? 'trips.fares_wait' : 'trips.no_fares') }}</p>
    @else
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($fares as $e)
                <li @class(['flex justify-between gap-3 py-2', 'text-gray-400 line-through' => ! $e->counts()])>
                    <a href="#v-{{ $e->voucher_id }}" class="min-w-0 hover:underline">{{ Display::date($e->voucher->voucher_date) }}@if ($e->label) · {{ $e->label }}@endif @if ($e->tickets) · {{ __('trips.tickets', ['count' => Display::number($e->tickets), 'fare' => Money::show($e->fare_paisa)]) }}@endif</a>
                    <span class="whitespace-nowrap font-medium">{{ Money::show($e->voucher->total_paisa) }}</span>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($take && in_array($trip->state, ['active', 'completed'], true))
        <form method="POST" action="{{ route('panel.trips.fares', $trip) }}" class="mt-3 grid gap-3 border-t border-gray-100 pt-3 sm:grid-cols-3" novalidate>
            @csrf<input type="hidden" name="form" value="fare"><input type="hidden" name="key" value="{{ old('form') === 'fare' ? old('key') : Str::uuid() }}">
            @include('trips::partials.box', ['form' => 'fare', 'type' => 'text', 'name' => 'label', 'label' => $w('label'), 'value' => null, 'needed' => false, 'max' => 80, 'help' => __('trips.help.label')])
            @include('trips::partials.box', ['form' => 'fare', 'type' => 'number', 'name' => 'tickets', 'label' => $w('tickets'), 'value' => null, 'needed' => false, 'help' => null])
            @include('trips::partials.box', ['form' => 'fare', 'type' => 'number', 'name' => 'fare', 'label' => $w('fare'), 'value' => null, 'needed' => false, 'help' => null])
            @include('trips::partials.box', ['form' => 'fare', 'type' => 'number', 'name' => 'fare_amount', 'label' => $w('fare_amount'), 'value' => null, 'needed' => false, 'help' => __('trips.help.fare_amount')])
            @include('trips::partials.box', ['form' => 'fare', 'type' => 'select', 'name' => 'account_id', 'label' => $w('account_id'), 'options' => $accounts, 'value' => $first, 'needed' => true, 'help' => null])
            @include('trips::partials.box', ['form' => 'fare', 'type' => 'date', 'name' => 'day', 'label' => $w('day'), 'value' => $trip->to_on && $trip->to_on->toDateString() < $today ? $trip->to_on->toDateString() : $today, 'needed' => true, 'help' => null])
            <div class="sm:col-span-3"><button type="submit" class="btn-primary">{{ __('trips.fare_save') }}</button></div>
        </form>
    @endif
</section>
