{{-- M43.02 Rules of a laundry (/panel/laundry_prices/settings). Needs $settings, $rules. Added by hand (batch 27). --}}
@php
    use App\Modules\LaundryPrices\Support\LaundrySettings; use App\Support\TickBox;
    $closed = TickBox::picked('closed_days', array_map(strval(...), $settings['closed_days']));
    $show = fn (?array $rule) => $rule === null ? '' : rtrim(rtrim(number_format($rule['value'] / 100, 2, '.', ''), '0'), '.');
@endphp
<x-layouts.panel :title="__('laundry_prices.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('laundry_prices.settings.title') }}</h1>
    @include('laundry_prices::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.laundry_prices.settings.save') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf @method('PUT')
        <section class="card"><h2 class="font-semibold">{{ __('laundry_prices.express.title') }}</h2><p class="help">{{ __('laundry_prices.express.help') }}</p>
            @for ($i = 0; $i < (int) LaundrySettings::get('express_rules_max'); $i++)
                @php $rule = $rules[$i] ?? null; $type = old("express.$i.type", $rule['type'] ?? 'percent'); @endphp
                <div class="mt-3 grid grid-cols-3 gap-2 border-t border-gray-100 pt-3">
                    @if ($rule)<input type="hidden" name="express[{{ $i }}][id]" value="{{ $rule['id'] }}">@endif
                    <x-form.number :name="'express['.$i.'][hours]'" :decimals="0" :label="__('laundry_prices.fields.express_hours')" :value="$rule['hours'] ?? null" />
                    <x-form.number :name="'express['.$i.'][value]'" :label="__('laundry_prices.fields.express_value')" :value="$show($rule)" />
                    <div><label for="type_{{ $i }}" class="label">{{ __('laundry_prices.fields.express_type') }}</label><select id="type_{{ $i }}" name="express[{{ $i }}][type]" class="input">@foreach (['percent', 'amount'] as $k)<option value="{{ $k }}" @selected($type === $k)>{{ __('laundry_prices.express.types.'.$k) }}</option>@endforeach</select></div>
                </div>
            @endfor
        </section>
        <section class="card"><h2 class="font-semibold">{{ __('laundry_prices.settings.days') }}</h2>
            {{ TickBox::mark('closed_days') }}
            <p class="mt-2 text-sm">{{ __('laundry_prices.fields.closed_days') }}</p>
            <div class="my-2 flex flex-wrap gap-3 text-sm">@foreach ([6, 0, 1, 2, 3, 4, 5] as $day)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="checkbox" name="closed_days[]" value="{{ $day }}" @checked(in_array((string) $day, $closed, true)) class="h-5 w-5 rounded border-gray-300 text-emerald-600"> {{ __('laundry_prices.weekdays.'.$day) }}</label>@endforeach</div>
            @error('closed_days')<p class="error">{{ $message }}</p>@enderror
            <p class="help mb-3">{{ __('laundry_prices.help.closed_days') }}</p>
            <div class="max-w-xs"><label for="ready_hour" class="label">{{ __('laundry_prices.fields.ready_hour') }}</label><input type="time" id="ready_hour" name="ready_hour" value="{{ old('ready_hour', $settings['ready_hour']) }}" @class(['input', 'input-error' => $errors->has('ready_hour')])>@error('ready_hour')<p class="error">{{ $message }}</p>@enderror</div>
        </section>
        <section class="card"><h2 class="font-semibold">{{ __('laundry_prices.settings.receipt') }}</h2>
            <x-form.textarea name="terms" :label="__('laundry_prices.fields.terms')" :value="$settings['terms']" rows="5" :maxlength="LaundrySettings::get('terms_max')" :help="__('laundry_prices.help.terms')" />
            <details class="mt-2 text-sm"><summary class="cursor-pointer font-medium">{{ __('laundry_prices.terms_sample.title') }}</summary><p class="mt-2 whitespace-pre-line rounded-lg bg-gray-50 p-3">{{ __('laundry_prices.terms_sample.text') }}</p></details>
        </section>
        <section class="card max-w-xl"><x-form.number name="photo_months" :decimals="0" :label="__('laundry_prices.fields.photo_months')" :value="$settings['photo_months']" :help="__('laundry_prices.help.photo_months')" required /></section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
