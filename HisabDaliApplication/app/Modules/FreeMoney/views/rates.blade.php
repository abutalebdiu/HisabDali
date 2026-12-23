{{-- M47.03 Rates written down and used (/panel/free_wallets/rates?currency=USD). Needs $rows, $currency, $currencies, $today. Added by hand (batch 29). --}}
@php use App\Modules\FreeProjects\Support\Fx; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon; $manage = Access::allows('service.freelance.money.manage'); @endphp
<x-layouts.panel :title="__('free_money.rates.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_money.rates.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('free_money.rates.help') }}</p>
    @include('free_money::partials.nav', ['at' => 'rates'])
    @if ($manage)
        <form method="POST" action="{{ route('panel.free_wallets.rates.store') }}" class="card mb-4 grid gap-3 sm:grid-cols-4" novalidate>@csrf
            <h2 class="font-semibold sm:col-span-4">{{ __('free_money.rates.new') }}</h2>
            <x-form.select name="currency" :label="__('free_money.fields.currency')" :options="$currencies" :value="$currency ?? 'USD'" required /><x-form.number name="rate" :label="__('free_money.fields.rate')" :decimals="4" required />
            <x-form.date name="day" :label="__('free_money.fields.day')" :value="$today" :max="$today" required /><x-form.text name="source" :label="__('free_money.fields.source')" :help="__('free_money.rates.source_help')" maxlength="100" />
            <div class="flex flex-wrap items-center gap-3 sm:col-span-4"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><span class="help">{{ __('free_money.rates.same_day') }}</span></div>
        </form>
    @endif
    <nav class="mb-3 flex flex-wrap gap-3 text-sm"><a href="{{ route('panel.free_wallets.rates') }}" @class(['underline', 'font-semibold' => $currency === null])>{{ __('free_money.rates.all') }}</a>@foreach (array_keys($currencies) as $code)<a href="{{ route('panel.free_wallets.rates', ['currency' => $code]) }}" @class(['underline', 'font-semibold' => $currency === $code])>{{ $code }}</a>@endforeach</nav>
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('free_money.rates.none') }}</p>
    @else<ul class="card divide-y divide-gray-100 !p-0">@foreach ($rows as $row)
        <li class="flex items-start justify-between gap-3 px-4 py-3 text-sm"><span class="min-w-0"><span class="font-medium tabular-nums">{{ Fx::showRate($row['rate'], $row['currency']) }}</span><span class="block text-xs text-gray-600">{{ Display::date(Carbon::parse($row['day'])) }} · @if ($row['link'])<a href="{{ $row['link'] }}" class="underline">{{ __('free_money.rates.from.'.$row['from']) }}</a>@else{{ __('free_money.rates.from.'.$row['from']) }}@endif @if ($row['words']) · {{ $row['words'] }}@endif</span></span>
            @if ($manage && $row['row'])<form method="POST" action="{{ route('panel.free_wallets.rates.destroy', $row['row']) }}">@csrf @method('DELETE')<button type="submit" class="text-xs text-red-700 underline">{{ __('free_money.rates.remove') }}</button></form>@endif</li>
    @endforeach</ul>@endif
</x-layouts.panel>
