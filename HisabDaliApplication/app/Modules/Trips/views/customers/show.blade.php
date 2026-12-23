{{-- M39.04 The loads of one customer: what is owed for each, one sum for several, one bill (/panel/trips/customers/{party}). Needs $party, $open, $loads (with money), $owed, $ahead, $all, $accounts, $today, $key. Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Access\Access; use App\Support\Display; $ticked = (array) old('loads', []); @endphp
<x-layouts.panel :title="$party->name">
    <a href="{{ route('panel.trips.customers') }}" class="btn-link !px-0">← {{ __('trips.nav.customers') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ $party->name }}</h1>
    <p class="mb-3 text-sm">@include('trips::partials.owed', ['paisa' => $owed - $ahead])@if ($all !== $owed - $ahead) <span class="text-gray-600">{{ __($all >= 0 ? 'trips.customers.all_owes' : 'trips.customers.all_ahead', ['amount' => Money::show($all)]) }}</span>@endif</p>
    <nav class="mb-4 flex flex-wrap gap-2 text-sm">
        @foreach (['open' => true, 'all' => false] as $word => $is)<a href="{{ route('panel.trips.customer', [$party] + ($is ? [] : ['show' => 'all'])) }}" @if ($open === $is) aria-current="page" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $open === $is, 'border-gray-200 bg-white text-gray-700' => $open !== $is])>{{ __('trips.customers.'.$word) }}</a>@endforeach
        @allowed('transport.trip.trip.manage')<a href="{{ route('panel.trips.create', ['customer' => $party->getKey()]) }}" class="btn-link">+ {{ __('trips.new') }}</a>@endallowed
    </nav>
    @if ($loads->isEmpty())<p class="card text-gray-600">{{ __('trips.customers.nothing') }}</p>
    @else
        {{-- One form with two buttons, so the ticks count for both without a script. --}}
        <form method="POST" action="{{ route('panel.trips.take', $party) }}" class="mb-4" novalidate>
            @csrf
            <p class="help mb-2">{{ __('trips.customers.tick') }}</p>
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">
                @foreach ($loads as $load)
                    @php $m = $load->money; $id = (string) $load->getKey(); @endphp
                    <li class="flex items-start gap-3 px-4 py-3">
                        <input type="checkbox" id="l-{{ $id }}" name="loads[]" value="{{ $id }}" class="mt-1 h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(in_array($id, $ticked, true)) @disabled(! $m['posted'])>
                        <div class="min-w-0 flex-1">
                            <label for="l-{{ $id }}" class="font-medium">{{ Display::date($load->trip->from_on) }}, {{ $load->from_place }} → {{ $load->to_place }}</label>
                            <p class="text-xs text-gray-600"><a href="{{ route('panel.trips.show', $load->trip) }}#load-{{ $id }}" class="hover:underline">{{ Display::digits($load->trip->code()) }}</a> · {{ Vehicles::label($load->trip->asset) }} · {{ __('trips.challan_no', ['number' => Display::digits($load->challan_no)]) }}@if ($load->goods) · {{ $load->goods }}@endif</p>
                            <p class="text-xs text-gray-600">@if ($m['posted']){{ __('trips.cols.freight') }} {{ Money::show($m['freight']) }}@else{{ __('trips.not_posted') }}@endif @if ($m['reduced'] > 0) · {{ __('trips.reduced') }} {{ Money::show($m['reduced']) }}@endif @if ($m['paid'] !== 0) · {{ __('trips.paid') }} {{ Money::signed($m['paid']) }}@endif</p>
                        </div>
                        <div class="shrink-0 text-right">@include('trips::partials.owed', ['paisa' => $m['owed'], 'posted' => $m['posted']])</div>
                    </li>
                @endforeach
            </ul>
            <button type="submit" formaction="{{ route('panel.trips.bill.pick', $party) }}" formtarget="_blank" class="btn-secondary mb-4 mt-3">{{ __('trips.customers.bill') }}</button>
            @if ($owed > 0 && Access::allows('transport.trip.money.take'))
                <section class="card max-w-3xl" aria-labelledby="take-title">
                    <h2 id="take-title" class="font-semibold">{{ __('trips.customers.take') }}</h2>
                    <p class="help mb-3">{{ __('trips.customers.take_help') }}</p>
                    <input type="hidden" name="key" value="{{ old('key', $key) }}">
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-form.number name="amount" :label="__('trips.fields.amount')" :value="Money::toTaka($owed)" required />
                        <x-form.select name="account_id" :label="__('trips.fields.account_id')" :options="$accounts" :value="array_key_first($accounts)" required />
                        <x-form.date name="day" :label="__('trips.fields.day')" :value="$today" :max="$today" required />
                    </div>
                    <button type="submit" class="btn-primary mt-3">{{ __('trips.customers.take_button') }}</button>
                </section>
            @endif
        </form>
    @endif
</x-layouts.panel>
