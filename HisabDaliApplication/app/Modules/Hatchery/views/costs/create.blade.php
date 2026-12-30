{{-- M85.05 What was used for a round or for brood fish: out of the store, bought, or in words. The ways are tabs over the form. Needs $on, $of, $items, $sources, $source, $stores, $formKey, $payments, $payment, $parties, $mayParty, $today. Added by hand (batch 47). --}}
@php
    use App\Modules\Hatchery\Models\HatchCost; use App\Support\Display;
    $old = is_string(old('source')) && in_array(old('source'), $sources, true) ? old('source') : null; $source = $old ?? $source ?? $sources[0];
    $kinds = $source === HatchCost::BOUGHT ? HatchCost::KINDS : HatchCost::GOODS; $names = array_map(fn ($k) => __('hatchery.kinds.'.$k), array_combine($kinds, $kinds));
    $back = $on === 'round' ? route('panel.hatchery.rounds.show', $of) : route('panel.hatchery.broods.show', $of);
@endphp
<x-layouts.panel :title="__('hatchery.add_cost')">
    <a href="{{ $back }}" class="btn-link !px-0">← {{ $on === 'round' ? $of->species.' · '.Display::date($of->day) : $of->species }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('hatchery.add_cost') }}</h1>
    <nav class="my-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('hatchery.fields.source') }}">@foreach ($sources as $s)<a href="{{ route('panel.hatchery.costs.create', ['on' => $on, 'of' => $of, 'source' => $s]) }}" @if ($s === $source) aria-current="true" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $s === $source, 'border-gray-200 bg-white text-gray-600' => $s !== $source])>{{ __('hatchery.sources.'.$s) }}</a>@endforeach</nav>
    <form method="POST" action="{{ route('panel.hatchery.costs.store', ['on' => $on, 'of' => $of]) }}" class="max-w-3xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="source" value="{{ $source }}">
        <section class="card space-y-3" aria-label="{{ __('hatchery.parts.used') }}">
            @if ($on === 'brood')<p class="help">{{ __('hatchery.help.brood_cost') }}</p>@endif
            @include('dairy_cows::partials.radios', ['name' => 'kind', 'label' => __('hatchery.fields.kind'), 'options' => $names, 'value' => $on === 'brood' ? 'feed' : 'hormone', 'required' => true])
            @if ($source === HatchCost::STOCK)
                <x-form.select name="item_id" :label="__('hatchery.fields.item_id')" :options="$items" :value="count($items) === 1 ? array_key_first($items) : null" required />
                @if ($stores !== [])<x-form.select name="store_id" :label="__('hatchery.fields.store_id')" :options="$stores" :value="array_key_first($stores)" />@endif
                <x-form.number name="qty" :label="__('hatchery.fields.qty')" :decimals="3" class="text-lg" required :help="__('hatchery.help.stock_qty')" />
            @else
                @if ($source === HatchCost::WORDS)<x-form.text name="name" :label="__('hatchery.fields.name')" maxlength="120" required />@else<x-form.text name="name" :label="__('hatchery.fields.name')" maxlength="120" />@endif
                <div class="grid grid-cols-2 gap-3"><x-form.number name="qty" :label="__('hatchery.fields.qty')" :decimals="3" /><x-form.text name="unit" :label="__('hatchery.fields.unit')" maxlength="20" /></div>
            @endif
            @if ($source === HatchCost::BOUGHT)<x-form.number name="cost" :label="__('hatchery.fields.cost')" class="text-lg" required />@endif
            <x-form.date name="day" :label="__('hatchery.fields.day')" :value="$today" :max="$today" required />
            <x-form.text name="from_whom" :label="__('hatchery.fields.from_whom')" maxlength="120" :help="__('hatchery.help.from_whom')" />
            <x-form.text name="note" :label="__('hatchery.fields.note')" maxlength="200" />
        </section>
        @if ($source === HatchCost::BOUGHT)<section class="card space-y-3" aria-label="{{ __('hatchery.parts.pay') }}">@include('hatchery::partials.pay', ['pays' => ['now', 'due']])</section>@endif
        <button type="submit" class="btn-primary w-full justify-center text-lg sm:w-auto">{{ __('hatchery.save') }}</button>
    </form>
</x-layouts.panel>
