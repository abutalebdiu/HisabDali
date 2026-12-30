{{-- M63.02 A customer brings a thing under warranty. Needs $warranty (or null), $unit, $number, $parties, $today, $key. Written by hand (batch 38). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('warranty_claims.new')">
    <a href="{{ route('panel.warranty_claims.index') }}" class="btn-link !px-0">← {{ __('warranty_claims.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('warranty_claims.new') }}</h1>
    @if (! $warranty)
        <form method="GET" action="{{ route('panel.warranty_claims.create') }}" class="card mb-4 flex max-w-3xl flex-wrap items-end gap-2" role="search"><label class="block grow"><span class="label">{{ __('warranty_claims.find') }}</span><input type="search" name="number" value="{{ $number }}" class="input font-mono" maxlength="60" autocomplete="off"></label><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button><a href="{{ route('panel.warranties.index') }}" class="btn-link">{{ __('warranty_claims.find_more') }}</a></form>
        @if ($number !== '')<p class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $unit ? __('warranty_claims.no_warranty', ['name' => $unit->item?->name]) : __('warranty_claims.not_ours') }}</p>@endif
    @endif
    <form method="POST" action="{{ route('panel.warranty_claims.store') }}" class="max-w-3xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}">
        <section class="card space-y-3">
            @if ($warranty)
                <input type="hidden" name="warranty_id" value="{{ $warranty->getKey() }}">
                <p class="font-semibold">{{ $warranty->item?->name }}</p>
                @if ($warranty->unit)<p class="font-mono text-sm">{{ $warranty->unit->label() }}</p>@endif
                <p @class(['text-sm', 'text-emerald-700' => $warranty->standing() === 'runs', 'text-amber-800' => $warranty->standing() !== 'runs'])>{{ __('warranties.standing.'.$warranty->standing()) }} · {{ __('warranties.until', ['day' => Display::date($warranty->ends_on)]) }} · {{ __('warranties.by.'.$warranty->given_by) }}</p>
                @if ($warranty->words)<p class="text-sm text-gray-600">{{ __('warranties.fields.words') }}: {{ $warranty->words }}</p>@endif
            @else
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-form.text name="thing" :label="__('warranty_claims.fields.thing')" :value="$unit?->item?->name" maxlength="160" required />
                    <x-form.text name="brand" :label="__('warranty_claims.fields.brand')" maxlength="60" />
                    <x-form.text name="number" :label="__('warranty_claims.fields.number')" :value="$unit?->number ?? $number" maxlength="60" />
                </div>
            @endif
            <x-form.textarea name="fault" :label="__('warranty_claims.fields.fault')" maxlength="500" rows="2" required />
            <x-form.checkbox name="has_slip" :label="__('warranty_claims.fields.has_slip')" />
            <x-form.date name="came_on" :label="__('warranty_claims.fields.came_on')" :value="$today" :max="$today" required />
        </section>
        <section class="card space-y-3">
            <h2 class="font-semibold">{{ __('warranty_claims.customer') }}</h2>
            @if ($warranty?->sale?->party)<p class="text-sm">{{ $warranty->sale->party->name }}</p><p class="help !mt-0">{{ __('warranty_claims.customer_other') }}</p>@else<p class="help !mt-0">{{ __('warranty_claims.customer_help') }}</p>@endif
            @allowed('core.party.party.view')@if ($parties !== [])<x-form.select name="party_id" :label="__('warranty_claims.fields.party_id')" :options="$parties" />@include('parties::partials.find_by_mobile', ['for' => 'party_id'])@endif @endallowed {{-- the box: batch 51 --}}
            <div class="grid gap-3 sm:grid-cols-2"><x-form.text name="name" :label="__('warranty_claims.fields.name')" maxlength="100" /><x-form.mobile name="mobile" :label="__('warranty_claims.fields.mobile')" /></div>
            @if ($errors->has('same_person'))<p class="error">{{ $errors->first('same_person') }}</p><x-form.checkbox name="same_person" :label="__('warranty_claims.same')" />@endif
        </section>
        <p class="text-sm text-gray-600">{{ __('warranty_claims.copy_data') }}</p>
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('warranty_claims.take') }}</button>
    </form>
</x-layouts.panel>
