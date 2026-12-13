{{--
    M04.03 Owner sets one unit's value for the business ("১ মণ = ? কেজি").
    The value applies from the chosen day; earlier entries keep the old one.
--}}
@php
    use App\Models\UnitConversion;
    use App\Support\Display;
    $en = app()->getLocale() === 'en';
    $unitName = $en ? $unit->name_en : $unit->name_bn;
    $baseName = $en ? $base?->name_en : $base?->name_bn;
@endphp

<x-layouts.panel :title="__('unit_conversions.business_set', ['unit' => $unitName])">
    <a href="{{ route('panel.unit_values.index') }}" class="text-sm text-emerald-700 hover:underline">← {{ __('unit_conversions.business_title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1">{{ __('unit_conversions.business_set', ['unit' => $unitName]) }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">
        @if ($inForce)
            {{ __('unit_conversions.now_used', ['sentence' => $inForce->sentence(), 'where' => $inForce->scope === 'business' ? __('unit_conversions.where.business') : $inForce->whereLabel()]) }}
        @else
            {{ __('unit_conversions.no_factor_help', ['unit' => $unitName]) }}
        @endif
    </p>

    <div class="grid gap-4 lg:grid-cols-3">
        <form method="POST" action="{{ route('panel.unit_values.store', $unit->key) }}" class="card lg:col-span-2" novalidate>
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number name="factor" :label="__('unit_conversions.how_many', ['unit' => $unitName, 'base' => $baseName])" :value="$inForce ? UnitConversion::trim($inForce->factor) : null" required :decimals="6"
                    :help="__('unit_conversions.range_help', ['min' => Display::number(UnitConversion::trim($range[0])), 'max' => Display::number(UnitConversion::trim($range[1])), 'base' => $baseName])" />
                <x-form.text type="date" name="valid_from" :label="__('unit_conversions.fields.valid_from')" :value="$today" required :help="__('unit_conversions.help.valid_from')" />
            </div>
            <p class="mt-4 rounded-lg bg-sky-50 px-4 py-3 text-sm text-sky-900">{{ __('unit_conversions.history_kept') }}</p>
            <div class="flex gap-2 mt-6">
                <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
                <a href="{{ route('panel.unit_values.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
            </div>
        </form>

        <aside class="card h-fit text-sm">
            <h2 class="font-semibold text-gray-900">{{ __('unit_conversions.business_history') }}</h2>
            @if ($history->isEmpty())
                <p class="mt-2 text-gray-600">{{ __('unit_conversions.business_history_empty') }}</p>
            @else
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($history as $row)
                        <li class="flex items-center justify-between gap-3 py-2">
                            <span>{{ $row->factorText() }} {{ $baseName }}<span class="block text-xs text-gray-500">{{ $row->creator?->name }}</span></span>
                            <span class="text-xs text-gray-500 whitespace-nowrap">{{ __('unit_conversions.from_date', ['date' => Display::date($row->valid_from)]) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </aside>
    </div>
</x-layouts.panel>
