{{-- M13.10 The list of instalments on paper: late ones and the next days, and the sums by month. Added by hand (batch 21). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
@include('instalments::partials.paper', ['title' => __('instalments.title')])
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-3xl p-4 sm:p-8">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden">
            <a href="{{ route('panel.instalments.index', array_filter(['q' => $search, 'kind' => $kind])) }}" class="btn-link !px-0 text-sm">← {{ __('instalments.title') }}</a>
            <button type="button" class="btn-primary" onclick="window.print()">{{ __('instalments.print') }}</button>
        </div>
        <header class="mb-4 border-b border-gray-300 pb-3"><p class="text-lg font-semibold">{{ $business->name }}</p><p class="text-sm text-gray-600">{{ __($kind ? 'instalments.kinds.'.$kind : 'instalments.all_kinds') }} · {{ __('instalments.printed', ['date' => Display::date(\Carbon\CarbonImmutable::parse($today))]) }}</p></header>
        @foreach ([[__('instalments.late_title'), $late], [__('instalments.soon_title', ['days' => Display::number(\App\Modules\Instalments\Support\InstalmentSettings::get('days_ahead'))]), $soon]] as [$heading, $items])
            @if ($items !== [])
                <h2 class="mb-1 mt-4 font-semibold">{{ $heading }}</h2>
                <table class="table">
                    <tbody>
                        @foreach ($items as $item)
                            <tr><td class="whitespace-nowrap">{{ Display::date(\Carbon\CarbonImmutable::parse($item['due_on'])) }}</td><td>{{ $item['what'] }}<span class="block text-xs text-gray-600">{{ $item['who'] }} · {{ $item['no'] ? __('instalments.no_of', ['no' => Display::number($item['no']), 'of' => Display::number($item['of'])]) : __('instalments.last_day') }}</span></td>
                                <td class="whitespace-nowrap text-right"><span class="block font-medium">{{ Money::show($item['left']) }}</span><span class="text-xs text-gray-600">{{ __($item['pays'] ? 'instalments.to_pay' : 'instalments.to_get') }}</span></td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        @endforeach
        @if ($late === [] && $soon === [])<p class="text-sm">{{ __('instalments.none_due', ['days' => Display::number(\App\Modules\Instalments\Support\InstalmentSettings::get('days_ahead'))]) }}</p>@endif
        <div class="mt-6">@include('instalments::partials.months')</div>
    </main>
</body>
</html>
