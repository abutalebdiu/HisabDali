{{-- M82.04 Dishes and raw material that were not sold, in one form (/panel/rest_waste/create). Needs $dishes, $things, $units, $dishRows, $goodRows, $today, $key. Added by hand (batch 46). --}}
@php use App\Modules\RestWaste\Support\Waste; $val = fn ($v) => is_scalar($v) ? (string) $v : ''; $reason = $val(old('reason')); @endphp
<x-layouts.panel :title="__('rest_waste.new')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.rest_waste.index') }}" class="btn-link !px-0">← {{ __('rest_waste.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('rest_waste.new') }}</h1>
    @if ($dishes === [] && $things === [])<p class="card max-w-2xl text-gray-600">{{ __('rest_waste.nothing_yet') }}</p>
    @else
        <form method="POST" action="{{ route('panel.rest_waste.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
            @foreach (['form', 'dishes', 'goods'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            <fieldset><legend class="label">{{ __('rest_waste.fields.reason') }}</legend>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">@foreach (Waste::REASONS as $one)<label class="flex min-h-12 items-center gap-2 rounded-lg border border-gray-300 px-3 py-2"><input type="radio" name="reason" value="{{ $one }}" class="h-5 w-5 text-emerald-600" @checked($reason === $one)> {{ __('rest_waste.reasons.'.$one) }}</label>@endforeach</div>
                @error('reason')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <x-form.text name="reason_words" :label="__('rest_waste.fields.reason_words')" maxlength="60" />
            @if ($dishes !== [])
                <fieldset class="space-y-2"><legend class="label">{{ __('rest_waste.form.dishes') }}</legend><p class="help !mt-0">{{ __('rest_waste.form.dishes_help') }}</p>
                    @for ($i = 0, $n = max(4, min(40, count($dishRows))); $i < $n; $i++) @php $r = is_array($dishRows[$i] ?? null) ? $dishRows[$i] : []; @endphp
                        <div class="grid grid-cols-[1fr_6rem] gap-2"><select name="dishes[{{ $i }}][item_id]" class="input" aria-label="{{ __('rest_waste.fields.dish') }}"><option value="">{{ __('rest_waste.fields.dish') }}</option>@foreach ($dishes as $id => $name)<option value="{{ $id }}" @selected($val($r['item_id'] ?? null) === (string) $id)>{{ $name }}</option>@endforeach</select><input type="text" name="dishes[{{ $i }}][qty]" value="{{ $val($r['qty'] ?? null) }}" inputmode="decimal" autocomplete="off" maxlength="20" class="input text-lg" placeholder="{{ __('rest_waste.fields.plates') }}" aria-label="{{ __('rest_waste.fields.plates') }}"></div>
                        @foreach (['item_id', 'qty'] as $f)@error("dishes.$i.$f")<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
                    @endfor
                </fieldset>
            @endif
            @if ($things !== [])
                <fieldset class="space-y-2"><legend class="label">{{ __('rest_waste.form.goods') }}</legend><p class="help !mt-0">{{ __('rest_waste.form.goods_help') }}</p>
                    @for ($i = 0, $n = max(3, min(40, count($goodRows))); $i < $n; $i++) @php $r = is_array($goodRows[$i] ?? null) ? $goodRows[$i] : []; @endphp
                        <div class="grid grid-cols-4 gap-2 sm:grid-cols-[1fr_7rem_7rem]"><select name="goods[{{ $i }}][item_id]" class="input col-span-4 sm:col-span-1" aria-label="{{ __('rest_waste.fields.thing') }}"><option value="">{{ __('rest_waste.fields.thing') }}</option>@foreach ($things as $id => $name)<option value="{{ $id }}" @selected($val($r['item_id'] ?? null) === (string) $id)>{{ $name }}</option>@endforeach</select><input type="text" name="goods[{{ $i }}][qty]" value="{{ $val($r['qty'] ?? null) }}" autocomplete="off" maxlength="40" class="input col-span-2 text-lg sm:col-span-1" placeholder="{{ __('rest_waste.fields.qty') }}" aria-label="{{ __('rest_waste.fields.qty') }}"><select name="goods[{{ $i }}][unit_id]" class="input col-span-2 sm:col-span-1" aria-label="{{ __('rest_waste.fields.unit_id') }}"><option value="">{{ __('rest_waste.fields.unit_id') }}</option>@foreach ($units as $id => $name)<option value="{{ $id }}" @selected($val($r['unit_id'] ?? null) === (string) $id)>{{ $name }}</option>@endforeach</select></div>
                        @foreach (['item_id', 'qty', 'unit_id'] as $f)@error("goods.$i.$f")<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
                    @endfor
                </fieldset>
            @endif
            <x-form.date name="day" :label="__('rest_waste.fields.day')" :value="$today" required />
            <button type="submit" class="btn-primary w-full justify-center !py-3 text-base sm:w-auto">{{ __('rest_waste.form.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
