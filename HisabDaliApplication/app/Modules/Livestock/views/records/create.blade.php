{{--
    M30.02 Write one record; only the fields of its kind are there, so it
    works without javascript. Needs $unit, $batch, $key, $kinds, $kind,
    $first (the record this one answers), $today, $formKey, $fish, $sources,
    $items, $stores, $payments, $payment, $parties, $waits, $entries. Added
    by hand (batch 25).
--}}
@php
    use App\Support\Display;
    $who = $batch ? $unit->asset->name.': '.$batch->operation->title : $unit->label();
    $medicine = in_array($kind, ['treatment', 'vaccine', 'worming'], true); $next = in_array($kind, ['vaccine', 'worming', 'breeding'], true);
    $units = collect((array) __('livestock.units'))->only($kind === 'feed' ? ['kg', 'maund', 'bag', 'bundle', 'litre'] : ($kind === 'water' ? ['kg', 'gram', 'litre', 'ml', 'bag'] : ($kind === 'breeding' ? ['piece', 'ml'] : ['ml', 'gram', 'piece', 'litre', 'kg'])))->all();
    $back = $batch ? route('panel.livestock.batches.show', $batch) : route('panel.livestock.show', $unit);
@endphp
<x-layouts.panel :title="__('livestock.records.'.$kind)">
    <a href="{{ $back }}" class="btn-link !px-0">← {{ $who }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('livestock.records.'.$kind) }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ $who }}</p>
    @if ($late ?? false)<p class="mb-3 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('livestock.late_write.days', ['from' => Display::date($batch->operation->starts_on), 'to' => Display::date($batch->operation->ends_on)]) }}</p>@endif
    <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('livestock.write') }}">@foreach ($kinds as $k)<a href="{{ route('panel.livestock.records.create', ['of' => $key, 'kind' => $k]) }}" @if ($k === $kind) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $k === $kind, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $k !== $kind])>{{ __('livestock.records.'.$k) }}</a>@endforeach</nav>

    <form method="POST" action="{{ route('panel.livestock.records.store') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="of" value="{{ $key }}"><input type="hidden" name="kind" value="{{ $kind }}">
        @foreach (['form_key', 'of', 'kind', 'answers'] as $hidden)@error($hidden)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        @if ($first)<input type="hidden" name="answers" value="{{ $first->getKey() }}"><p class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{{ __('livestock.care.'.$first->kind, ['name' => $first->detail('name', '')]) }}: {{ Display::date($first->next_on) }}</p>@endif

        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.date name="done_on" :label="__('livestock.fields.done_on')" :value="$today" :max="$today" required :help="$kind === 'treatment' ? __('livestock.help.done_treatment') : null" />
            @if (count($fish) > 1 && in_array($kind, ['weight', 'death'], true))<x-form.select name="kind_id" :label="__('livestock.fields.kind_id')" :options="$fish" />@endif
            @if ($kind === 'feed')<x-form.text name="name" :label="__('livestock.fields.feed_name')" maxlength="100" />@endif
            @if ($kind === 'water')
                <x-form.select name="work" :label="__('livestock.fields.work')" :options="(array) __('livestock.works')" required />
                <x-form.text name="name" :label="__('livestock.fields.material')" maxlength="100" />
            @endif
            @if ($medicine)
                <x-form.text name="name" :label="__($kind === 'vaccine' ? 'livestock.fields.vaccine_name' : 'livestock.fields.medicine')" :value="$first?->detail('name')" maxlength="120" required />
                @if ($kind === 'treatment')<div class="sm:col-span-2"><x-form.text name="seen" :label="__('livestock.fields.seen')" maxlength="300" :help="__('livestock.help.seen')" /></div>@endif
                <x-form.text name="dose" :label="__('livestock.fields.dose')" maxlength="120" :help="__('livestock.help.dose')" />
                <x-form.text name="by_whom" :label="__('livestock.fields.by_whom')" maxlength="100" />
                @if ($entries !== [])<x-form.select name="entry_id" :label="__('livestock.fields.entry_id')" :options="$entries" :help="__('livestock.help.entry')" />@endif
            @endif
            @if ($kind === 'weight')
                <x-form.number name="qty" :label="__($batch ? 'livestock.fields.weight_average' : 'livestock.fields.weight')" :decimals="3" required :help="$unit->isPond() ? __('livestock.help.sample_fish') : null" />
                @if ($batch)<x-form.number name="sample" :label="__('livestock.fields.sample')" :decimals="0" />@endif
            @endif
            @if ($kind === 'milk')<x-form.number name="morning" :label="__('livestock.fields.morning')" /><x-form.number name="evening" :label="__('livestock.fields.evening')" />@endif
            @if ($kind === 'drink')<x-form.number name="qty" :label="__('livestock.fields.drunk')" required />@endif
            @if ($kind === 'eggs')<x-form.number name="qty" :label="__('livestock.fields.good')" :decimals="0" required /><x-form.number name="broken" :label="__('livestock.fields.broken')" :decimals="0" />@endif
            @if ($kind === 'death')
                @if ($batch)<x-form.number name="heads" :label="__('livestock.fields.dead')" :decimals="0" required />@else<input type="hidden" name="heads" value="1">@error('heads')<p class="error">{{ $message }}</p>@enderror @endif
                <x-form.text name="cause" :label="__('livestock.fields.cause')" maxlength="200" />
                <x-form.checkbox name="lost" :label="__('livestock.fields.lost')" />
            @endif
            @if ($kind === 'birth')<x-form.number name="heads" :label="__('livestock.fields.born_alive')" :decimals="0" required /><x-form.number name="dead_born" :label="__('livestock.fields.dead_born')" :decimals="0" />@endif
            @if ($kind === 'breeding')<x-form.text name="name" :label="__('livestock.fields.bull')" maxlength="100" /><x-form.text name="by_whom" :label="__('livestock.fields.by_whom')" maxlength="100" />@endif
        </section>

        @if ($sources !== [])
            <fieldset class="card space-y-3"><legend class="float-left mb-1 w-full font-semibold">{{ __('livestock.parts.cost') }}</legend>
                <div class="clear-both flex flex-wrap gap-2 text-sm">@foreach ($sources as $source)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="source" value="{{ $source }}" class="h-5 w-5" @checked(old('source', 'none') === $source)> {{ __('livestock.sources.'.$source) }}</label>@endforeach</div>
                @error('source')<p class="error">{{ $message }}</p>@enderror
                <div class="grid grid-cols-2 gap-4"><x-form.number name="qty" :label="__('livestock.fields.qty')" :decimals="3" /><x-form.select name="unit" :label="__('livestock.fields.unit')" :options="$units" :value="array_key_first($units)" /></div>
                @if ($items !== [])
                    <details @if (old('source') === 'stock') open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('livestock.sources.stock') }}</summary>
                        <div class="mt-3 grid gap-4 sm:grid-cols-2"><x-form.select name="item_id" :label="__('livestock.fields.item_id')" :options="$items" />@if (count($stores) > 1)<x-form.select name="stock_location_id" :label="__('livestock.fields.stock_location_id')" :options="$stores" :value="array_key_first($stores)" />@else<input type="hidden" name="stock_location_id" value="{{ array_key_first($stores) }}">@endif</div></details>
                @endif
                @if (in_array('bought', $sources, true))
                    <details @if (old('source') === 'bought') open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('livestock.sources.bought') }}</summary>
                        <div class="mt-3 grid gap-4 sm:grid-cols-2">
                            <x-form.number name="cost" :label="__('livestock.fields.cost')" />
                            <x-form.select name="pay" :label="__('livestock.fields.pay')" :options="(array) __('livestock.pays')" value="now" />
                            <x-form.select name="payment_account_id" :label="__('livestock.fields.payment_account_id')" :options="$payments" :value="$payment" />
                            <x-form.select name="party_id" :label="__('livestock.fields.party_id')" :options="$parties" />
                        </div></details>
                @endif
            </fieldset>
        @endif

        @if ($medicine)
            <fieldset class="card"><legend class="float-left mb-1 w-full font-semibold">{{ __('livestock.parts.after') }}</legend>
                <p class="help clear-both mb-3">{{ __('livestock.fields.wait') }}. {{ __('livestock.help.wait') }}</p>
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">@foreach ($waits as $what)<x-form.number name="wait[{{ $what }}]" :label="__('livestock.waits.'.$what)" :decimals="0" />@endforeach</div>
            </fieldset>
        @endif
        @if ($next)
            <section class="card grid gap-4 sm:grid-cols-2">
                <x-form.date name="next_on" :label="__($kind === 'breeding' ? 'livestock.fields.expected_on' : 'livestock.fields.next_on')" :help="__($kind === 'breeding' ? 'livestock.help.expected_on' : 'livestock.help.next_on')" />
                <x-form.number name="remind_days" :label="__('livestock.fields.remind_days')" :value="\App\Modules\Livestock\Support\LivestockSettings::get('remind_days')" :decimals="0" />
            </section>
        @endif
        <section class="card"><x-form.textarea name="note" :label="__('livestock.fields.note')" maxlength="500" /></section>
        <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
