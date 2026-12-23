{{-- M81.01 What the price of this service depends on, on its page. Needs $serviceItem (options loaded), $option (a new one), $offers. Added by hand (batch 22). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceCatalog\Support\ServiceSettings; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('admin.service.update'); $show = fn (?int $paisa) => $paisa === null ? '—' : Money::show($paisa);
@endphp
<section id="options" class="scroll-mt-4">
    <h2 class="font-semibold">{{ __('service_catalog.option.many') }}</h2>
    <p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('service_catalog.option.intro_'.$serviceItem->price_type) }} {{ __('service_catalog.option.offered', ['count' => Display::number($offers)]) }}</p>
    @if (! $serviceItem->isQuoted() && $serviceItem->options->where('is_active', true)->isEmpty())
        <p class="mt-2 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('service_catalog.option.missing') }}</p>
    @endif
    @if ($serviceItem->options->isNotEmpty())
        <div class="card mt-3 overflow-x-auto p-0">
            <table class="table">
                <thead><tr>
                    <th>{{ __('service_catalog.option.fields.name_bn') }}</th><th>{{ __('service_catalog.option.fields.name_en') }}</th>
                    <th class="text-right">{{ __('service_catalog.option.fields.min_price') }}</th><th class="text-right">{{ __('service_catalog.option.fields.max_price') }}</th><th class="text-right">{{ __('service_catalog.option.fields.suggest_price') }}</th>
                    <th>{{ __('service_catalog.option.fields.is_active') }}</th><th class="text-right">{{ __('ui.actions') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($serviceItem->options as $row)
                        <tr>
                            <td>{{ $row->name_bn }}</td><td>{{ $row->name_en }}</td>
                            <td class="whitespace-nowrap text-right">{{ $show($row->min_paisa) }}</td><td class="whitespace-nowrap text-right">{{ $show($row->max_paisa) }}</td><td class="whitespace-nowrap text-right">{{ $show($row->suggest_paisa) }}</td>
                            <td>{{ $row->is_active ? __('ui.yes') : __('ui.no') }}</td>
                            <td class="text-right">@if ($may)<a href="{{ route('admin.service_options.edit', [$serviceItem, $row]) }}" class="btn-link">{{ __('ui.edit') }}</a>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @unless (ServiceSettings::get('limits_on'))<p class="mt-2 text-xs text-gray-500">{{ __('service_catalog.option.limits_off') }}</p>@endunless
    @endif
    @if ($may)
        <details class="card mt-3" @if ($errors->any() || $serviceItem->options->isEmpty()) open @endif>
            <summary class="cursor-pointer font-medium text-indigo-700">+ {{ __('ui.add_new', ['item' => __('service_catalog.option.one')]) }}</summary>
            <form method="POST" action="{{ route('admin.service_options.store', $serviceItem) }}" class="mt-4" novalidate>
                @csrf
                @include('service_catalog::service_items._option_form')
                <button type="submit" class="btn-primary mt-4">{{ __('ui.save') }}</button>
            </form>
        </details>
    @endif
</section>
