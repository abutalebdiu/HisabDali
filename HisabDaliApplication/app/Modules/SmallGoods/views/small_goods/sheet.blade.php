{{-- M66.02 Many goods at once: a sheet of rows; what was refused stays typed with its reason. Needs $count. Written by hand (batch 39). --}}
@php
    use App\Modules\SmallGoods\Support\SmallSheet; use App\Support\Display;
    $old = array_values(array_filter((array) old('rows', []), 'is_array'));
    $was = fn (int $i, string $key) => is_scalar($old[$i][$key] ?? null) ? (string) $old[$i][$key] : '';
    $widths = ['name' => 'col-span-2 sm:col-span-4 lg:w-56', 'kind' => 'lg:w-36', 'unit' => 'lg:w-28', 'pieces' => 'lg:w-20', 'buy' => 'lg:w-24', 'sell' => 'lg:w-24', 'qty' => 'lg:w-20', 'code' => 'lg:w-32'];
@endphp
<x-layouts.panel :title="__('small_goods.sheet.title')">
    <a href="{{ route('panel.small_goods.index') }}" class="btn-link !px-0">← {{ __('small_goods.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('small_goods.sheet.title') }}</h1>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('small_goods.sheet.help') }}</p>
    <form method="POST" action="{{ route('panel.small_goods.sheet.store') }}" class="space-y-3" novalidate>
        @csrf
        @for ($i = 0; $i < $count; $i++)
            <fieldset @class(['card !p-3', 'border-red-300' => $errors->has('rows.'.$i.'.*')])><legend class="sr-only">{{ __('small_goods.sheet.row', ['n' => Display::number($i + 1)]) }}</legend>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:flex lg:flex-wrap">
                    @foreach (SmallSheet::FIELDS as $key)
                        <label class="{{ $widths[$key] }} block text-xs text-gray-600">{{ __('small_goods.sheet.fields.'.$key) }}
                            @if ($key === 'kind')<select name="rows[{{ $i }}][kind]" class="input mt-1">@foreach (SmallSheet::KINDS as $kind)<option value="{{ $kind }}" @selected(($was($i, 'kind') ?: 'pen_pencil') === $kind)>{{ __('book_goods.options.kind.'.$kind) }}</option>@endforeach</select>
                            @elseif ($key === 'unit')<select name="rows[{{ $i }}][unit]" class="input mt-1">@foreach (array_keys(SmallSheet::UNITS) as $unit)<option value="{{ $unit }}" @selected(($was($i, 'unit') ?: 'piece') === $unit)>{{ __('small_goods.units.'.$unit) }}</option>@endforeach</select>
                            @else<input type="text" name="rows[{{ $i }}][{{ $key }}]" value="{{ $was($i, $key) }}" autocomplete="off" @if (! in_array($key, ['name', 'code'], true)) inputmode="decimal" @endif @class(['input mt-1', 'input-error' => $errors->has('rows.'.$i.'.'.$key)])>@endif
                            @error('rows.'.$i.'.'.$key)<span class="error block">{{ $message }}</span>@enderror
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endfor
        <button type="submit" class="btn-primary">{{ __('small_goods.sheet.save') }}</button>
    </form>
</x-layouts.panel>
