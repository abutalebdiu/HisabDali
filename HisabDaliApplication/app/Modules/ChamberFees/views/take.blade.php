{{-- M76.02 Take the fee of a visit, or a visit without a fee (/panel/chamber_fees/take?serial=). No field for a name or a word about the patient. Needs what ChamberFeeController::create gives. Added by hand (batch 44). --}}
@php use App\Modules\ChamberSerials\Support\Hours; use App\Modules\Ledger\Support\Money; use App\Support\Display; $picked = is_string(old('kind')) ? old('kind') : $kind; $unset = in_array(null, $rates, true); $sittingNow = is_string(old('sitting')) ? old('sitting') : ''; $open = $sittings->reject(fn ($x) => $x->off)->values(); @endphp
<x-layouts.panel :title="__('chamber_fees.take.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $serial ? __('chamber_fees.take.for', ['serial' => $serial->plain()]) : __('chamber_fees.take.title') }}</h1>
    @include('chamber_fees::partials.nav')
    @if (! $serial && $mayGive)@include('chamber_places::partials.choose')@endif
    @if (! $mayGive)<p class="card max-w-xl text-gray-700">{{ __('chamber_fees.take.no_serial_key') }}</p>@else
    <form method="POST" action="{{ route('panel.chamber_fees.take.store') }}" class="card max-w-xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $key }}">
        @if ($serial)<input type="hidden" name="serial" value="{{ $serial->getKey() }}">@else @if ($place)<input type="hidden" name="place" value="{{ $place->getKey() }}">@endif<p class="text-sm text-gray-600">{{ __('chamber_fees.take.walk_in') }}</p>
            @if ($open->count() > 1)<fieldset><legend class="label">{{ __('chamber_fees.fields.sitting') }}</legend><div class="grid gap-2 sm:grid-cols-2">@foreach ($open as $x)<label class="flex min-h-12 items-center gap-2 rounded-lg border border-gray-300 px-3 py-2"><input type="radio" name="sitting" value="{{ $x->schedule->getKey() }}" class="h-5 w-5 text-emerald-600" @checked($sittingNow === (string) $x->schedule->getKey())> {{ Hours::span($x->from, $x->until) }}</label>@endforeach</div></fieldset>@endif
            @error('sure')<label class="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-3 text-sm font-medium text-amber-900"><input type="checkbox" name="sure" value="1" class="h-5 w-5"> {{ __('chamber_fees.take.yes') }}</label>@enderror
        @endif
        @if ($last)<p class="text-sm text-gray-700">{{ __('chamber_fees.take.last', ['day' => Display::date(\Illuminate\Support\Carbon::parse($last))]) }}</p>@endif
        <fieldset><legend class="label">{{ __('chamber_fees.fields.kind') }}</legend>
            <div class="grid gap-2">@foreach ($rates as $k => $rate)<label class="flex min-h-14 items-center gap-3 rounded-lg border border-gray-300 px-3 py-2"><input type="radio" name="kind" value="{{ $k }}" class="h-6 w-6 text-emerald-600" @checked($picked === $k)><span class="flex-1 font-medium">{{ __('chamber_fee_rates.options.kind.'.$k) }}</span><span class="text-lg font-semibold tabular-nums">{{ $rate === null ? '' : ($rate->amount_paisa === 0 ? __('chamber_fees.take.free') : Money::show($rate->amount_paisa)) }}</span>@if ($rate === null)<span class="text-sm text-gray-600">{{ __('chamber_fees.take.not_set') }}</span>@endif</label>@endforeach</div></fieldset>
        <x-form.select name="account_id" :label="__('chamber_fees.fields.account_id')" :options="$accounts" :value="$account" />
        @if ($unset)<x-form.number name="taken" :label="__('chamber_fees.fields.taken')" :help="__('chamber_fees.take.write_sum').($rates === array_filter($rates, fn ($r) => $r === null) ? '' : ' '.__('chamber_fees.take.less_help'))" />@endif
        @if ($less > 0)
            <details @if ($errors->hasAny(['taken', 'why']) || filled(old('why')) || (! $unset && filled(old('taken')))) open @endif><summary class="cursor-pointer font-medium text-emerald-800">{{ __('chamber_fees.take.less') }}</summary>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    @unless ($unset)<x-form.number name="taken" :label="__('chamber_fees.fields.taken')" :help="__('chamber_fees.take.less_help')" />@endunless
                    <x-form.select name="why" :label="__('chamber_fees.fields.why')" :options="__('chamber_fees.why')" /></div>
                @unless ($manage)<p class="help">{{ __('chamber_fees.take.less_some', ['n' => Display::number($less)]) }}</p>@endunless</details>
        @else<p class="text-xs text-gray-600">{{ __('chamber_fees.take.less_none') }}</p>@endif
        <details @if ($errors->has('day') || (is_string(old('day')) && old('day') !== $today)) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('chamber_fees.take.other_day') }}</summary><div class="mt-2"><x-form.date name="day" :label="__('chamber_fees.fields.day')" :value="$today" /></div></details>
        <button type="submit" class="btn-primary w-full justify-center py-3 text-lg">{{ __('chamber_fees.buttons.taken') }}</button>
    </form>
    @if (array_filter($rates) === [])@allowed('health.chamber.fee.manage')<p class="mt-3 max-w-xl text-sm text-gray-600">{{ __('chamber_fees.take.set_first') }} <a href="{{ route('panel.chamber_fee_rates.index') }}" class="underline">{{ __('chamber_fees.nav.rates') }}</a></p>@endallowed @endif
    @endif
</x-layouts.panel>
