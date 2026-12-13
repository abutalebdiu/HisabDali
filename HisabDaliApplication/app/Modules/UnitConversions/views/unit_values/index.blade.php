{{--
    M04.03 "এককের মাপ" for one business (part of PG-A61): মণ, বিঘা, কাঠা with
    the value in force today, where it comes from, and a later value if one
    is waiting. Only the owner sees "বদলান".
--}}
@php
    use App\Support\Display;
    $en = app()->getLocale() === 'en';
    $sourceClass = ['platform' => 'bg-gray-100 text-gray-700', 'location' => 'bg-sky-50 text-sky-700', 'business' => 'bg-emerald-50 text-emerald-700', 'item' => 'bg-violet-50 text-violet-700'];
@endphp

<x-layouts.panel :title="__('unit_conversions.business_title')">
    <a href="{{ route('panel.business.show') }}" class="text-sm text-emerald-700 hover:underline">← {{ __('unit_conversions.back_business') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1">{{ __('unit_conversions.business_title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('unit_conversions.business_intro') }}</p>

    <div class="grid gap-3 sm:grid-cols-3">
        @foreach ($rows as $row)
            @php $unitName = $en ? $row['unit']->name_en : $row['unit']->name_bn; $baseName = $en ? $row['base']?->name_en : $row['base']?->name_bn; @endphp
            <section class="card !p-4 flex flex-col">
                <div class="flex items-start justify-between gap-2">
                    <h2 class="font-semibold text-gray-900">{{ __('unit_conversions.one_unit', ['unit' => $unitName]) }}</h2>
                    @if ($row['in_force'])
                        <span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs {{ $sourceClass[$row['in_force']->scope] }}">{{ $row['in_force']->scope === 'business' ? __('unit_conversions.where.business') : $row['in_force']->whereLabel() }}</span>
                    @endif
                </div>

                @if ($row['in_force'])
                    <p class="mt-2 text-3xl font-semibold text-gray-900">{{ $row['in_force']->factorText() }} <span class="text-base font-normal text-gray-600">{{ $baseName }}</span></p>
                    <p class="text-xs text-gray-500">{{ __('unit_conversions.from_date', ['date' => Display::date($row['in_force']->valid_from)]) }}</p>
                @else
                    <p class="mt-2 text-lg font-medium text-gray-500">{{ __('unit_conversions.not_set') }}</p>
                    <p class="text-xs text-amber-700">{{ __('unit_conversions.no_factor_help', ['unit' => $unitName]) }}</p>
                @endif

                @if ($row['upcoming'])
                    <p class="mt-2 rounded-lg bg-sky-50 px-3 py-2 text-xs text-sky-900">{{ __('unit_conversions.upcoming_note', ['date' => Display::date($row['upcoming']->valid_from), 'factor' => $row['upcoming']->factorText(), 'base' => $baseName]) }}</p>
                @endif

                <div class="mt-auto pt-3">
                    @allowed('core.business.settings.update')
                    <a href="{{ route('panel.unit_values.edit', $row['unit']->key) }}" class="btn-secondary w-full justify-center">{{ __('unit_conversions.change') }}</a>
                    @endallowed
                </div>
            </section>
        @endforeach
    </div>

    <div class="card mt-4 text-sm text-gray-600">
        <h2 class="font-semibold text-gray-900">{{ __('unit_conversions.how_title') }}</h2>
        <ul class="mt-2 list-disc pl-5 space-y-1.5">
            @foreach (__('unit_conversions.how') as $line)
                <li>{{ $line }}</li>
            @endforeach
        </ul>
    </div>
</x-layouts.panel>
