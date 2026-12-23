{{--
    M37.05 Writing a repair on one page: what was done, labour and parts
    bought, parts out of the own stock, how it is paid. Works without
    javascript. Needs $vehicle, $many, $meter, $parties, $mayParty, $mayPaper,
    $services, $service, $names, $items, $stores, $payments, $payment,
    $formKey, $rows. Added by hand (batch 24).
--}}
@php
    use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; use Illuminate\Support\Carbon;
    $today = now('Asia/Dhaka')->toDateString();
    // Hidden rows with something in them, or with a mistake, stand open after a refusal.
    $more = fn (string $part) => collect((array) old($part, []))->keys()->contains(fn ($i) => (int) $i >= $rows['open']);
@endphp
<x-layouts.panel :title="__('vehicle_costs.new')">
    <a href="{{ route('panel.vehicle_costs.vehicle', $vehicle) }}" class="btn-link !px-0">← {{ Vehicles::label($vehicle) }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('vehicle_costs.new') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ Vehicles::label($vehicle) }}@if ($many) · <a href="{{ route('panel.vehicle_costs.jobs.create') }}" class="underline">{{ __('vehicle_costs.change_vehicle') }}</a>@endif</p>
    <form method="POST" action="{{ route('panel.vehicle_costs.jobs.store') }}" enctype="multipart/form-data" class="max-w-3xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="asset_id" value="{{ $vehicle->getKey() }}">
        @foreach (['form_key', 'asset_id'] as $hidden)@error($hidden)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <datalist id="usual-parts">@foreach ($names as $name)<option value="{{ $name }}"></option>@endforeach</datalist>

        <section class="card grid gap-4 sm:grid-cols-2" aria-label="{{ __('vehicle_costs.parts.what') }}">
            <div class="sm:col-span-2"><x-form.text name="title" :label="__('vehicle_costs.fields.title')" maxlength="150" required :help="__('vehicle_costs.help.title')" /></div>
            <x-form.date name="done_on" :label="__('vehicle_costs.fields.done_on')" :value="$today" :max="$today" required />
            <x-form.number name="value" :label="__('vehicle_costs.fields.value')" :decimals="1" :help="$meter ? __('vehicle_costs.help.value', ['value' => Display::quantity($meter['value']), 'day' => Display::date(Carbon::parse($meter['on']))]) : __('vehicle_costs.help.value_none')" />
            @if ($services->isNotEmpty())
                <div class="sm:col-span-2"><label for="service_id" class="label">{{ __('vehicle_costs.fields.service_id') }}</label>
                    <select id="service_id" name="service_id" class="input"><option value="">{{ __('vehicle_costs.no_service') }}</option>@foreach ($services as $s)<option value="{{ $s->getKey() }}" @selected((string) old('service_id', is_string($service) ? $service : '') === (string) $s->getKey())>{{ $s->name }}@if ($s->next_on) ({{ Display::date($s->next_on) }})@endif</option>@endforeach</select>
                    <p class="help">{{ __('vehicle_costs.help.service') }}</p>@error('service_id')<p class="error">{{ $message }}</p>@enderror</div>
            @endif
        </section>

        <fieldset class="card space-y-3"><legend class="float-left mb-1 w-full font-semibold">{{ __('vehicle_costs.parts.money') }}</legend>
            <div class="clear-both sm:w-1/2"><x-form.number name="labour" :label="__('vehicle_costs.fields.labour')" /></div>
            <p class="help">{{ __('vehicle_costs.help.bought') }}</p>
            @error('bought')<p class="error" role="alert">{{ $message }}</p>@enderror
            @include('vehicle_costs::jobs._rows', ['part' => 'bought', 'from' => 0, 'until' => $rows['open']])
            <details @if ($more('bought')) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">+ {{ __('vehicle_costs.more_rows') }}</summary><div class="mt-3 space-y-3">@include('vehicle_costs::jobs._rows', ['part' => 'bought', 'from' => $rows['open'], 'until' => $rows['bought']])</div></details>
        </fieldset>

        @if ($items !== [])
            <details class="card" @if (old('stock') || $errors->has('stock') || $errors->has('stock.*')) open @endif><summary class="cursor-pointer font-semibold">{{ __('vehicle_costs.parts.stock') }}</summary>
                <div class="mt-3 space-y-3"><p class="help">{{ __('vehicle_costs.help.stock') }}</p>
                    @error('stock')<p class="error" role="alert">{{ $message }}</p>@enderror
                    @include('vehicle_costs::jobs._rows', ['part' => 'stock', 'from' => 0, 'until' => $rows['open']])
                    <details @if ($more('stock')) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">+ {{ __('vehicle_costs.more_rows') }}</summary><div class="mt-3 space-y-3">@include('vehicle_costs::jobs._rows', ['part' => 'stock', 'from' => $rows['open'], 'until' => $rows['stock']])</div></details>
                </div>
            </details>
        @endif

        <fieldset class="card space-y-3"><legend class="float-left mb-1 w-full font-semibold">{{ __('vehicle_costs.parts.pay') }}</legend>
            <div class="clear-both flex flex-wrap gap-2 text-sm">@foreach (['now', 'part', 'due'] as $pay)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="pay" value="{{ $pay }}" class="h-5 w-5" @checked(old('pay', 'now') === $pay)> {{ __('vehicle_costs.pays.'.$pay) }}</label>@endforeach</div>
            @error('pay')<p class="error">{{ $message }}</p>@enderror
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="payment_account_id" :label="__('vehicle_costs.fields.payment_account_id')" :options="$payments" :value="$payment" />
                <x-form.number name="paid" :label="__('vehicle_costs.fields.paid')" :help="__('vehicle_costs.help.paid')" />
                <x-form.select name="party_id" :label="__('vehicle_costs.fields.party_id')" :options="$parties" :help="__('vehicle_costs.help.party')" />
                @if ($mayParty)<x-form.text name="party_name" :label="__('vehicle_costs.fields.party_name')" maxlength="100" />@endif
            </div>
            <p class="help">{{ __('vehicle_costs.help.nothing') }}</p>
        </fieldset>

        <section class="card grid gap-4 sm:grid-cols-2" aria-label="{{ __('vehicle_costs.parts.more') }}">
            @if ($mayPaper)<div class="sm:col-span-2"><label for="paper" class="label">{{ __('vehicle_costs.fields.paper') }}</label><input type="file" id="paper" name="paper" accept="image/jpeg,image/png,image/webp,application/pdf" class="input"><p class="help">{{ __('vehicle_costs.help.paper') }}</p>@error('paper')<p class="error">{{ $message }}</p>@enderror</div>@endif
            <x-form.textarea name="note" :label="__('vehicle_costs.fields.note')" maxlength="500" />
        </section>
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
