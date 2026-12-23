{{-- M39.04 Loads of a trip: what, for whom, freight, money. Part of trips.show and with its variables. Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Trips\Support\Freight; use App\Support\Display; use Illuminate\Support\Str; $qty = fn ($v) => Display::quantity($v); @endphp
<section class="mb-4 scroll-mt-4" id="loads" aria-labelledby="loads-title">
    <h2 id="loads-title" class="mb-2 font-semibold">{{ __('trips.parts.loads') }} ({{ Display::number($trip->loads->count()) }})</h2>
    @if ($trip->loads->isEmpty())<p class="card mb-3 text-sm text-gray-600">{{ __('trips.no_loads') }}</p>@endif
    <ul class="space-y-3">
        @foreach ($trip->loads as $l)
            @php $id = (string) $l->getKey(); $m = $loads[$id]; $sum = Freight::of($l); $guess = $sum ?? Freight::guess($l); $unit = __('trips.weight_units.'.($l->weight_unit ?? 'ton')); $short = Freight::short($l); @endphp
            <li class="card scroll-mt-4" id="load-{{ $id }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-medium"><a href="{{ route('panel.trips.customer', $l->party) }}" class="hover:underline">{{ $l->party->name }}</a> @if ($l->goods)<span class="font-normal text-gray-700">· {{ $l->goods }}</span>@endif</p>
                        <p class="text-sm text-gray-600">{{ $l->from_place }} → {{ $l->to_place }} · {{ __('trips.challan_no', ['number' => Display::digits($l->challan_no)]) }}</p>
                        <p class="text-sm text-gray-600">
                            @if ($l->weight_loaded !== null){{ __('trips.loaded', ['weight' => $qty($l->weight_loaded).' '.$unit]) }}@endif @if ($l->weight_unloaded !== null)· {{ __('trips.unloaded', ['weight' => $qty($l->weight_unloaded).' '.$unit]) }}@endif @if ($short)<span class="text-amber-800">({{ __('trips.short', ['weight' => $qty($short).' '.$unit]) }})</span>@endif
                            @unless ($l->isFixed())<span class="block">{{ Money::show($l->rate_paisa) }} {{ __('trips.rate_units.'.$l->rate_unit) }}, {{ __('trips.weigh_by.'.$l->weigh_by) }}</span>@endunless
                        </p>
                        @if ($l->note)<p class="text-sm">{{ $l->note }}</p>@endif
                    </div>
                    <div class="text-right">
                        <p class="text-lg font-semibold">{{ $m['posted'] ? Money::show($m['freight']) : ($guess === null ? '—' : Money::show($guess)) }}</p>
                        @if ($m['posted'])@include('trips::partials.owed', ['paisa' => $m['owed']])
                        @else<p class="text-xs text-gray-500">{{ __($sum === null ? 'trips.no_weight' : 'trips.not_posted') }}</p>@if ($m['owed'] !== 0)<p class="text-sm">@include('trips::partials.owed', ['paisa' => $m['owed'], 'posted' => false])</p>@endif
                        @endif
                    </div>
                </div>
                @if (($entries[$id] ?? collect())->isNotEmpty())
                    <ul class="mt-2 border-t border-gray-100 pt-2 text-sm">
                        @foreach ($entries[$id] as $e)<li @class(['flex justify-between gap-3', 'text-gray-400 line-through' => ! $e->counts()])><a href="#v-{{ $e->voucher_id }}" class="hover:underline">{{ Display::date($e->voucher->voucher_date) }} · {{ __('trips.entries.'.$e->kind) }}@if ($e->kind === 'freight' && $e->voucher->paid_paisa > 0) ({{ __('trips.at_once', ['amount' => Money::show($e->voucher->paid_paisa)]) }})@endif</a><span class="whitespace-nowrap">{{ Money::show($e->voucher->total_paisa) }}</span></li>@endforeach
                    </ul>
                @endif
                @if ($live)
                    <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                        <a href="{{ route('panel.trips.loads.challan', [$trip, $l]) }}" class="btn-secondary !py-1.5" target="_blank" rel="noopener">{{ __('trips.challan.print') }}</a>
                        @if ($manage && ! $m['posted'])<a href="{{ route('panel.trips.loads.edit', [$trip, $l]) }}" class="btn-link">{{ __('ui.edit') }}</a>
                            @if (($entries[$id] ?? collect())->isEmpty())<form method="POST" action="{{ route('panel.trips.loads.destroy', [$trip, $l]) }}" onsubmit="return confirm(@js(__('trips.load_drop_sure')))">@csrf @method('DELETE')<button type="submit" class="btn-link !text-red-700">{{ __('trips.load_drop') }}</button></form>@endif
                        @endif
                    </div>
                    @if ($take && ($m['posted'] ? $m['owed'] > 0 : $guess === null || $guess > $m['paid']))
                        @php $f = 'in-'.$id; @endphp
                        <details class="mt-2" @if (old('form') === $f) open @endif>
                            <summary class="cursor-pointer text-sm font-medium text-emerald-800">{{ __($m['posted'] ? 'trips.take' : 'trips.take_ahead') }}</summary>
                            <form method="POST" action="{{ route('panel.trips.loads.receive', [$trip, $l]) }}" class="mt-2 grid gap-3 sm:grid-cols-4" novalidate>
                                @csrf<input type="hidden" name="form" value="{{ $f }}"><input type="hidden" name="key" value="{{ old('form') === $f ? old('key') : Str::uuid() }}">
                                @include('trips::partials.box', ['form' => $f, 'type' => 'number', 'name' => 'amount', 'label' => $w('amount'), 'value' => $m['posted'] ? Money::toTaka($m['owed']) : null, 'needed' => true, 'help' => null])
                                @include('trips::partials.box', ['form' => $f, 'type' => 'select', 'name' => 'account_id', 'label' => $w('account_id'), 'options' => $accounts, 'value' => $first, 'needed' => true, 'help' => null])
                                @include('trips::partials.box', ['form' => $f, 'type' => 'date', 'name' => 'day', 'label' => $w('day'), 'value' => $today, 'needed' => true, 'help' => null])
                                <div class="flex items-end"><button type="submit" class="btn-primary">{{ __('trips.take_button') }}</button></div>
                            </form>
                        </details>
                    @endif
                    @if ($manage && ! $m['posted'] && $sum !== null && $trip->state !== 'planned')
                        @php $f = 'fr-'.$id; @endphp
                        <details class="mt-2" @if (old('form') === $f) open @endif>
                            <summary class="cursor-pointer text-sm font-medium text-emerald-800">{{ __('trips.post') }}</summary>
                            <p class="help">{{ __('trips.help.post') }}</p>
                            <form method="POST" action="{{ route('panel.trips.loads.freight', [$trip, $l]) }}" class="mt-2 grid gap-3 sm:grid-cols-4" novalidate>
                                @csrf<input type="hidden" name="form" value="{{ $f }}"><input type="hidden" name="key" value="{{ old('form') === $f ? old('key') : Str::uuid() }}">
                                @include('trips::partials.box', ['form' => $f, 'type' => 'date', 'name' => 'day', 'label' => $w('day'), 'value' => $today, 'needed' => true, 'help' => null])
                                @if ($take)
                                    @include('trips::partials.box', ['form' => $f, 'type' => 'number', 'name' => 'paid', 'label' => $w('paid'), 'value' => null, 'needed' => false, 'help' => null])
                                    @include('trips::partials.box', ['form' => $f, 'type' => 'select', 'name' => 'account_id', 'label' => $w('account_id'), 'options' => $accounts, 'value' => $first, 'needed' => false, 'help' => null])
                                @endif
                                <div class="flex items-end"><button type="submit" class="btn-primary">{{ __('trips.post') }}</button></div>
                            </form>
                        </details>
                    @endif
                    @if ($undo && $m['posted'] && $m['freight'] > $m['reduced'])
                        @php $f = 'less-'.$id; @endphp
                        <details class="mt-2" @if (old('form') === $f) open @endif>
                            <summary class="cursor-pointer text-sm font-medium text-emerald-800">{{ __('trips.reduce') }}</summary>
                            <p class="help">{{ __('trips.help.reduce') }}</p>
                            <form method="POST" action="{{ route('panel.trips.loads.reduce', [$trip, $l]) }}" class="mt-2 grid gap-3 sm:grid-cols-4" novalidate>
                                @csrf<input type="hidden" name="form" value="{{ $f }}"><input type="hidden" name="key" value="{{ old('form') === $f ? old('key') : Str::uuid() }}">
                                @include('trips::partials.box', ['form' => $f, 'type' => 'number', 'name' => 'amount', 'label' => $w('less'), 'value' => null, 'needed' => true, 'help' => null])
                                @include('trips::partials.box', ['form' => $f, 'type' => 'text', 'name' => 'why', 'label' => $w('why'), 'value' => null, 'needed' => true, 'help' => null, 'max' => 200])
                                @include('trips::partials.box', ['form' => $f, 'type' => 'date', 'name' => 'day', 'label' => $w('day'), 'value' => $today, 'needed' => true, 'help' => null])
                                <div class="flex items-end"><button type="submit" class="btn-secondary">{{ __('trips.reduce') }}</button></div>
                            </form>
                        </details>
                    @endif
                @endif
                @if ($take && $m['owed'] < 0)
                    @php $f = 'back-'.$id; @endphp
                    <details class="mt-2" @if (old('form') === $f) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-emerald-800">{{ __('trips.give_back') }}</summary>
                        <form method="POST" action="{{ route('panel.trips.loads.refund', [$trip, $l]) }}" class="mt-2 grid gap-3 sm:grid-cols-4" novalidate>
                            @csrf<input type="hidden" name="form" value="{{ $f }}"><input type="hidden" name="key" value="{{ old('form') === $f ? old('key') : Str::uuid() }}">
                            @include('trips::partials.box', ['form' => $f, 'type' => 'number', 'name' => 'amount', 'label' => $w('amount'), 'value' => $m['posted'] ? Money::toTaka(-$m['owed']) : null, 'needed' => true, 'help' => null])
                            @include('trips::partials.box', ['form' => $f, 'type' => 'select', 'name' => 'account_id', 'label' => $w('from_account'), 'options' => $accounts, 'value' => $first, 'needed' => true, 'help' => null])
                            @include('trips::partials.box', ['form' => $f, 'type' => 'date', 'name' => 'day', 'label' => $w('day'), 'value' => $today, 'needed' => true, 'help' => null])
                            <div class="flex items-end"><button type="submit" class="btn-secondary">{{ __('trips.give_back') }}</button></div>
                        </form>
                    </details>
                @endif
            </li>
        @endforeach
    </ul>
    @if ($manage && $live)
        <details class="card mt-3 scroll-mt-4" id="new-load" @if (old('form') === 'load' || ($trip->loads->isEmpty() && $open)) open @endif>
            <summary class="cursor-pointer font-medium">+ {{ __($trip->loads->isEmpty() ? 'trips.load_first' : 'trips.load_more') }}</summary>
            @if ($trip->loads->isNotEmpty())<p class="help">{{ __('trips.help.way_back') }}</p>@endif
            <form method="POST" action="{{ route('panel.trips.loads.store', $trip) }}" class="mt-3" novalidate>
                @csrf<input type="hidden" name="form" value="load"><input type="hidden" name="key" value="{{ old('form') === 'load' ? old('key') : Str::uuid() }}">
                @include('trips::loads._fields', ['at' => '', 'load' => null, 'party' => null])
                <button type="submit" class="btn-primary mt-4">{{ __('trips.load_save') }}</button>
            </form>
        </details>
    @endif
</section>
