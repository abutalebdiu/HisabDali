{{-- M85.04 Rows of a harvest: pond and kind, size, maund and kilos, pieces, rate. Needs $from, $until, $choices, $pond, $priced. Added by hand (batch 47). --}}
@php use App\Support\Display; @endphp
@for ($i = $from; $i < $until; $i++)
    @php $k = 'rows.'.$i; $of = is_string($v = old($k.'.of')) ? $v : ''; @endphp
    <fieldset class="space-y-3 rounded-lg border border-gray-200 p-3" data-row><legend class="px-1 text-sm text-gray-600">{{ __('fish_sales.row', ['n' => Display::number($i + 1)]) }}</legend>
        <div class="grid gap-3 sm:grid-cols-2">
            <div><label for="rows_{{ $i }}_of" class="label">{{ __('fish_sales.fields.of') }}</label>
                <select id="rows_{{ $i }}_of" name="rows[{{ $i }}][of]" class="input">
                    @if (count($choices) !== 1 || $i > 0)<option value="">{{ __('ui.select_one') }}</option>@endif
                    @foreach ($choices as $batch => $c)<optgroup label="{{ $c['label'] }}">@foreach ($c['options'] as $value => $o)<option value="{{ $value }}" data-avg="{{ $o['avg'] }}" @selected($of !== '' ? $of === $value : ($i === 0 && $pond === (string) $batch && $loop->first))>{{ $c['label'] }}: {{ $o['label'] }}@if ($o['alive'] !== null) ({{ __('fish_sales.about', ['n' => Display::number($o['alive'])]) }})@endif</option>@endforeach</optgroup>@endforeach
                </select>@error($k.'.of')<p class="error">{{ $message }}</p>@enderror</div>
            <x-form.text :name="'rows['.$i.'][grade]'" :label="__('fish_sales.fields.grade')" maxlength="40" :placeholder="__('fish_sales.help.grade')" />
        </div>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <x-form.number :name="'rows['.$i.'][maund]'" :label="__('fish_sales.fields.maund')" class="text-lg" />
            <x-form.number :name="'rows['.$i.'][kg]'" :label="__('fish_sales.fields.kg')" class="text-lg" />
            <x-form.number :name="'rows['.$i.'][pieces]'" :label="__('fish_sales.fields.pieces')" :decimals="0" />
            <x-form.number :name="'rows['.$i.'][per_kg]'" :label="__('fish_sales.fields.per_kg')" />
        </div>
        @if ($priced)
            <div class="grid grid-cols-2 gap-3">
                <x-form.number :name="'rows['.$i.'][rate]'" :label="__('fish_sales.fields.rate')" class="text-lg" />
                <div><label for="rows_{{ $i }}_rate_by" class="label">{{ __('fish_sales.fields.rate_by') }}</label><select id="rows_{{ $i }}_rate_by" name="rows[{{ $i }}][rate_by]" class="input">@foreach (['kg', 'maund', 'all'] as $by)<option value="{{ $by }}" @selected(old($k.'.rate_by', 'kg') === $by)>{{ __('fish_sales.rate_by.'.$by) }}</option>@endforeach</select>@error($k.'.rate_by')<p class="error">{{ $message }}</p>@enderror</div>
            </div>
        @endif
        <div data-other><x-form.text :name="'rows['.$i.'][other_name]'" :label="__('fish_sales.fields.other_name')" maxlength="60" /></div>
    </fieldset>
@endfor
