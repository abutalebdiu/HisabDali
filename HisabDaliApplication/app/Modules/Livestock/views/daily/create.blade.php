{{-- M30.02 The sheet of one day: every animal, batch and cycle with the few fields that fit it, saved at once. Needs $holders, $cut, $items, $stores, $waiting, $today, $formKey. Added by hand (batch 25). --}}
@php use App\Modules\Livestock\Support\Records; use App\Support\Display; @endphp
<x-layouts.panel :title="__('livestock.daily')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('livestock.daily') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('livestock.help.daily') }}</p>
    @include('livestock::partials.nav', ['at' => 'daily'])
    @if ($holders->isEmpty())<p class="card text-gray-600">{{ __('livestock.daily_none') }}</p>
    @else
        @if ($cut)<p class="card mb-3 text-sm text-amber-800">{{ __('livestock.daily_most', ['n' => Display::number($cut)]) }}</p>@endif
        <form method="POST" action="{{ route('panel.livestock.daily.store') }}" class="space-y-3" novalidate>
            @csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            @foreach (['form_key', 'rows', 'stock_location_id', 'item_id', 'qty'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            <section class="card grid gap-3 sm:grid-cols-2 lg:max-w-2xl">
                <x-form.date name="done_on" :label="__('livestock.fields.done_on')" :value="$today" :max="$today" required />
                @if (count($stores) > 1)<x-form.select name="stock_location_id" :label="__('livestock.fields.stock_location_id')" :options="$stores" :value="array_key_first($stores)" />@elseif ($stores !== [])<input type="hidden" name="stock_location_id" value="{{ array_key_first($stores) }}">@endif
            </section>
            <div class="grid gap-3 lg:grid-cols-2">
                @foreach ($holders as $h)
                    @php $n = 'rows['.$h->key.']'; $fits = Records::kindsFor($h->unit, $h->batch); @endphp
                    <fieldset class="card !p-3">
                        <legend class="float-left mb-2 w-full text-sm font-semibold">{{ $h->label }} @if ($h->batch)<span class="font-normal text-gray-600">({{ __($h->heads->estimated ? 'livestock.now.about' : 'livestock.now.heads', ['n' => Display::number($h->alive)]) }})</span>@endif</legend>
                        <div class="clear-both">@include('livestock::partials.waiting', ['waiting' => $waiting[$h->key] ?? [], 'short' => true])</div>
                        @error('rows.'.$h->key)<p class="error" role="alert">{{ $message }}</p>@enderror
                        <div class="mt-1 grid grid-cols-2 gap-2 sm:grid-cols-4">
                            <x-form.number :name="$n.'[feed]'" :label="__('livestock.records.feed').($items === [] ? ' ('.__('livestock.units.kg').')' : '')" :decimals="3" />
                            @if ($items !== [])<div class="sm:col-span-1"><label for="{{ 'item_'.$h->key }}" class="label">{{ __('livestock.feed_from') }}</label><select id="{{ 'item_'.$h->key }}" name="{{ $n }}[item_id]" class="input"><option value="">{{ __('livestock.sources.none') }} ({{ __('livestock.units.kg') }})</option>@foreach ($items as $id => $label)<option value="{{ $id }}" @selected(old('rows.'.$h->key.'.item_id') === $id)>{{ $label }}</option>@endforeach</select>@error('rows.'.$h->key.'.item_id')<p class="error">{{ $message }}</p>@enderror</div>@endif
                            @if (in_array('milk', $fits, true))<x-form.number :name="$n.'[morning]'" :label="__('livestock.fields.morning')" /><x-form.number :name="$n.'[evening]'" :label="__('livestock.fields.evening')" />@endif
                            @if (in_array('eggs', $fits, true))<x-form.number :name="$n.'[good]'" :label="__('livestock.fields.good')" :decimals="0" /><x-form.number :name="$n.'[broken]'" :label="__('livestock.fields.broken')" :decimals="0" />@endif
                            @if ($h->batch)<x-form.number :name="$n.'[dead]'" :label="__('livestock.dead_today')" :decimals="0" />@endif
                        </div>
                    </fieldset>
                @endforeach
            </div>
            <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
