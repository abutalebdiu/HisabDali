{{-- M63.02 One warranty: until when, by whom, where to; the card, the words to copy, a change with a word. Needs $warranty, $text, $centers, $claims. Written by hand (batch 38). --}}
@php use App\Support\Access\Access; use App\Support\Display; $standing = $warranty->standing(); $seesSale = Access::allows('core.sales.sale.view'); @endphp
<x-layouts.panel :title="__('warranties.one')">
    <a href="{{ route('panel.warranties.index') }}" class="btn-link !px-0">← {{ __('warranties.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $warranty->item?->name }}</h1>@if ($warranty->unit)<p class="font-mono"><a href="{{ route('panel.serials.show', $warranty->unit) }}" class="hover:underline">{{ $warranty->unit->label() }}</a></p>@elseif ($warranty->qty > 1)<p class="text-gray-600">{{ __('warranties.pieces', ['n' => Display::number($warranty->qty), 'back' => Display::number($warranty->qty_back)]) }}</p>@endif</div>
        <span @class(['rounded-full px-3 py-1', 'bg-emerald-100 text-emerald-800' => $standing === 'runs', 'bg-gray-100 text-gray-700' => $standing !== 'runs'])>{{ __('warranties.standing.'.$standing) }}</span>
    </div>
    <div class="grid max-w-4xl gap-4 lg:grid-cols-2">
        <dl class="card grid grid-cols-[9rem_1fr] gap-x-4 gap-y-2 text-sm">
            <dt class="text-gray-600">{{ __('warranties.fields.starts_on') }}</dt><dd>{{ Display::date($warranty->starts_on) }}</dd>
            <dt class="text-gray-600">{{ __('warranties.fields.ends_on') }}</dt><dd class="font-semibold">{{ Display::date($warranty->ends_on) }}</dd>
            @if ($warranty->replace_until)<dt class="text-gray-600">{{ __('warranties.fields.replace_until') }}</dt><dd>{{ Display::date($warranty->replace_until) }}</dd>@endif
            <dt class="text-gray-600">{{ __('warranties.fields.given_by') }}</dt><dd>{{ __('warranties.by.'.$warranty->given_by) }}</dd>
            <dt class="text-gray-600">{{ __('warranties.card.memo') }}</dt><dd>@if ($seesSale)<a href="{{ route('panel.sales.show', $warranty->voucher_id) }}" class="btn-link !px-0">{{ $warranty->sale?->number }}</a> · {{ $warranty->sale?->party?->name ?? __('sales.cash_buyer') }}@else{{ $warranty->sale?->number }}@endif</dd>
            @if ($warranty->center)<dt class="text-gray-600">{{ __('warranties.fields.service_center_id') }}</dt><dd>{{ $warranty->center->label() }}@foreach (['place', 'phone', 'hours'] as $f)@if ($warranty->center->{$f})<span class="block text-gray-600">{{ $warranty->center->{$f} }}</span>@endif @endforeach</dd>@endif
            @if ($warranty->words)<dt class="text-gray-600">{{ __('warranties.fields.words') }}</dt><dd class="whitespace-pre-line">{{ $warranty->words }}</dd>@endif
            @if ($warranty->note)<dt class="text-gray-600">{{ __('warranties.changed_why') }}</dt><dd>{{ $warranty->note }}</dd>@endif
        </dl>
        <section class="card space-y-3 text-sm">
            <p class="flex flex-wrap gap-2">
                <a href="{{ route('panel.warranties.card', $warranty) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('warranties.card.print') }}</a>
                @if ($standing !== 'void' && $claims->every(fn ($c) => $c->state === 'done'))@allowed('commerce.phone_shop.warranty.manage')<a href="{{ route('panel.warranty_claims.create', ['warranty' => $warranty->getKey()]) }}" class="btn-primary">{{ __('warranties.claim') }}</a>@endallowed @endif
            </p>
            <label class="block"><span class="label">{{ __('warranties.card.copy') }}</span><textarea class="input text-sm" rows="7" readonly onfocus="this.select()">{{ $text }}</textarea></label>
            @foreach ($claims as $claim)<p><a href="{{ route('panel.warranty_claims.show', $claim) }}" class="btn-link !px-0">{{ __('warranty_claims.no', ['n' => Display::number($claim->no)]) }}</a> · {{ __('warranty_claims.states.'.$claim->state) }} · {{ Display::date($claim->came_on) }}</p>@endforeach
        </section>
    </div>
    @allowed('commerce.phone_shop.warranty.manage')
        <details class="card mt-4 max-w-4xl" @if ($errors->any()) open @endif><summary class="cursor-pointer font-medium">{{ __('warranties.change') }}</summary>
            <form method="POST" action="{{ route('panel.warranties.update', $warranty) }}" class="mt-3 grid gap-4 sm:grid-cols-2" novalidate>@csrf @method('PUT')
                <x-form.select name="given_by" :label="__('warranties.fields.given_by')" :options="(array) __('warranties.by')" :value="$warranty->given_by" required />
                @if ($centers !== [])<x-form.select name="service_center_id" :label="__('warranties.fields.service_center_id')" :options="$centers" :value="$warranty->service_center_id" />@endif
                <x-form.date name="ends_on" :label="__('warranties.fields.ends_on')" :value="$warranty->ends_on->toDateString()" required />
                <x-form.date name="replace_until" :label="__('warranties.fields.replace_until')" :value="$warranty->replace_until?->toDateString()" />
                <x-form.textarea name="words" :label="__('warranties.fields.words')" :value="$warranty->words" maxlength="500" rows="2" />
                <x-form.text name="note" :label="__('warranties.fields.note')" :value="''" maxlength="200" required />
                <div class="self-end"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div>
            </form></details>
    @endallowed
</x-layouts.panel>
